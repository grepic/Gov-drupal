<?php

declare(strict_types=1);

namespace Drupal\gov_lookup\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\Markup;

/**
 * /my-address and /api/gov/lookup?address=.
 */
final class LookupController extends ControllerBase {

  private function address(): string {
    return mb_substr(trim((string) \Drupal::request()->query->get('address', '')), 0, 120);
  }

  public function page(): array {
    $address = $this->address();
    $html = '<form class="gov-lookup" role="search" method="get"><p><label for="gov-lookup-address">' . Html::escape((string) $this->t('Your street address')) . '</label> <input id="gov-lookup-address" name="address" autocomplete="street-address" value="' . Html::escape($address) . '" placeholder="123 Main St"></p><p><button type="submit">' . Html::escape((string) $this->t('Look up')) . '</button></p></form>';
    if ($address !== '') {
      $found = gov_lookup($address);
      if (!$found) {
        $html .= '<p role="status">' . Html::escape((string) $this->t('We could not find that address. Check the house number and street name, or contact the city.')) . '</p>';
      }
      else {
        $html .= '<div role="status">';
        foreach ($found as $z) {
          $html .= '<dl class="gov-fields">';
          foreach ($z['answers'] as $a) {
            $html .= '<div class="gov-field"><dt>' . Html::escape($a['label']) . '</dt><dd>' . Html::escape($a['value']) . '</dd></div>';
          }
          $html .= '</dl>';
        }
        $html .= '</div>';
      }
    }
    return [
      '#markup' => Markup::create($html),
      '#cache' => ['contexts' => ['url.query_args:address'], 'tags' => ['node_list:gov_zone']],
    ];
  }

  public function api(): CacheableJsonResponse {
    $res = new CacheableJsonResponse(['results' => gov_lookup($this->address())]);
    $res->addCacheableDependency((new CacheableMetadata())->setCacheContexts(['url.query_args:address'])->setCacheTags(['node_list:gov_zone']));
    return $res;
  }

}
