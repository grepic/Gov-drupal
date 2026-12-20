<?php

declare(strict_types=1);

namespace Drupal\gov_sso\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Url;
use Drupal\gov_sso\Oidc;
use Drupal\user\Entity\User;
use GuzzleHttp\ClientInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * OpenID Connect authorization code flow with PKCE.
 */
final class SsoController extends ControllerBase {

  public function __construct(private readonly ClientInterface $http) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('http_client'));
  }

  private function settings(): array {
    return $this->config('gov_sso.settings')->get() ?? [];
  }

  private function discovery(): ?array {
    $issuer = rtrim((string) ($this->settings()['issuer'] ?? ''), '/');
    $cid = 'gov_sso:discovery:' . md5($issuer);
    if ($cached = \Drupal::cache()->get($cid)) {
      return $cached->data;
    }
    try {
      $doc = json_decode((string) $this->http->request('GET', $issuer . '/.well-known/openid-configuration', ['timeout' => 10])->getBody(), TRUE);
    }
    catch (\Throwable) {
      return NULL;
    }
    if (!is_array($doc) || empty($doc['authorization_endpoint']) || empty($doc['token_endpoint'])) {
      return NULL;
    }
    \Drupal::cache()->set($cid, $doc, time() + 86400);
    return $doc;
  }

  private function fail(string $code): RedirectResponse {
    $this->getLogger('gov_sso')->warning('SSO sign-in failed: @code', ['@code' => $code]);
    $this->messenger()->addError($this->t('Signing in with your organization account did not work. Try again, or sign in with your password.'));
    return new RedirectResponse(Url::fromRoute('user.login')->toString());
  }

  private function redirectUri(): string {
    return Url::fromRoute('gov_sso.callback', [], ['absolute' => TRUE])->toString();
  }

  public function login(Request $request): RedirectResponse {
    $s = $this->settings();
    $disc = gov_sso_enabled() ? $this->discovery() : NULL;
    if (!$disc) {
      return $this->fail('provider');
    }
    [$verifier, $challenge] = Oidc::pkce();
    $state = Oidc::random();
    $nonce = Oidc::random();
    $session = $request->getSession();
    $session->set('gov_sso', ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'time' => time()]);
    $url = Oidc::authorize_url($disc['authorization_endpoint'], (string) $s['client_id'], $this->redirectUri(), $state, $nonce, $challenge);
    $response = new TrustedRedirectResponse($url);
    $response->getCacheableMetadata()->setCacheMaxAge(0);
    return $response;
  }

  public function callback(Request $request): RedirectResponse {
    $s = $this->settings();
    $saved = $request->getSession()->get('gov_sso');
    $request->getSession()->remove('gov_sso');
    $state = (string) $request->query->get('state', '');
    $code = (string) $request->query->get('code', '');
    if (!is_array($saved) || $code === '' || !hash_equals((string) $saved['state'], $state) || time() - (int) $saved['time'] > 600) {
      return $this->fail('state');
    }
    $disc = $this->discovery();
    if (!$disc) {
      return $this->fail('provider');
    }
    try {
      $res = $this->http->request('POST', $disc['token_endpoint'], [
        'timeout' => 10,
        'form_params' => [
          'grant_type' => 'authorization_code',
          'code' => $code,
          'redirect_uri' => $this->redirectUri(),
          'client_id' => $s['client_id'],
          'client_secret' => $s['client_secret'],
          'code_verifier' => $saved['verifier'],
        ],
      ]);
      $tokens = json_decode((string) $res->getBody(), TRUE);
    }
    catch (\Throwable) {
      return $this->fail('token');
    }
    $claims = is_array($tokens) && !empty($tokens['id_token']) ? Oidc::payload((string) $tokens['id_token']) : NULL;
    if (!$claims || Oidc::check_claims($claims, (string) ($disc['issuer'] ?? $s['issuer']), (string) $s['client_id'], (string) $saved['nonce'], time())) {
      return $this->fail('claims');
    }
    $email = Oidc::email($claims);
    if ($email === '') {
      return $this->fail('email');
    }
    $users = $this->entityTypeManager()->getStorage('user')->loadByProperties(['mail' => $email]);
    $user = reset($users) ?: NULL;
    if (!$user) {
      if (!Oidc::domain_allowed($email, (string) $s['domains'])) {
        return $this->fail('domain');
      }
      $user = User::create([
        'name' => mb_substr(strstr($email, '@', TRUE) . '-' . substr(md5($email), 0, 6), 0, 60),
        'mail' => $email,
        'init' => $email,
        'pass' => \Drupal::service('password_generator')->generate(32),
        'status' => 1,
      ]);
    }
    if (!$user->isActive()) {
      return $this->fail('blocked');
    }
    $groups = $claims[$s['groups_claim'] ?: 'groups'] ?? [];
    $valid = array_keys($this->entityTypeManager()->getStorage('user_role')->loadMultiple());
    // Roles are only added from the mapping, never removed. Administrator is never mapped.
    foreach (array_intersect(Oidc::roles(is_array($groups) ? array_map('strval', $groups) : [], (string) $s['mapping'], ''), $valid) as $rid) {
      if (!in_array($rid, ['anonymous', 'authenticated', 'administrator'], TRUE)) {
        $user->addRole($rid);
      }
    }
    $user->save();
    user_login_finalize($user);
    return new RedirectResponse(Url::fromRoute('<front>')->toString());
  }

}
