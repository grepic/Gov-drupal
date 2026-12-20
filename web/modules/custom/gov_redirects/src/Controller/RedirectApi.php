<?php

declare(strict_types=1);

namespace Drupal\gov_redirects\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\gov_redirects\Normalizer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET /api/gov/redirect?path=/old/page.aspx – for headless frontends before they show "not found".
 */
final class RedirectApi extends ControllerBase {

  public function lookup(Request $request): JsonResponse {
    $source = Normalizer::normalize((string) $request->query->get('path', ''));
    $row = \Drupal::database()->select('gov_redirects', 'r')->fields('r', ['id', 'target', 'code'])->condition('source', $source)->execute()->fetchAssoc();
    if (!$row) {
      return new JsonResponse(['target' => NULL], 404);
    }
    \Drupal::database()->update('gov_redirects')->expression('hits', 'hits + 1')->condition('id', $row['id'])->execute();
    return new JsonResponse(['target' => $row['target'], 'code' => (int) $row['code']]);
  }

}
