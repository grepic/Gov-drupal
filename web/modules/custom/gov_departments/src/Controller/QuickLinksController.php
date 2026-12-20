<?php

declare(strict_types=1);

namespace Drupal\gov_departments\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;

/**
 * GET /api/gov/quick-links: the "I want to…" tiles for a headless front end.
 */
final class QuickLinksController extends ControllerBase {

  public function links(): CacheableJsonResponse {
    $base = \Drupal::request()->getBasePath();
    $links = array_map(static function (array $l) use ($base): array {
      $url = (string) $l['url'];
      if ($base !== '' && str_starts_with($url, $base . '/')) {
        $url = substr($url, strlen($base));
      }
      return ['label' => (string) $l['label'], 'url' => $url, 'icon' => (string) ($l['icon'] ?? 'info')];
    }, gov_departments_quick_links());
    $res = new CacheableJsonResponse(['links' => $links]);
    $res->addCacheableDependency((new CacheableMetadata())->setCacheTags(['node_list:gov_service', 'gov_quick_links']));
    return $res;
  }

}
