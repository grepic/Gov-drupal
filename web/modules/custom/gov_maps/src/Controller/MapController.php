<?php

declare(strict_types=1);

namespace Drupal\gov_maps\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * /map – every node with coordinates (locations, listings, sites).
 */
final class MapController extends ControllerBase {

  public function page(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $points = [];
    $items = [];
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('status', 1)->condition('type', ['gov_location', 'gov_listing', 'gov_property'], 'IN')->range(0, 500)->execute();
    foreach ($storage->loadMultiple($ids) as $node) {
      $short = preg_replace('/^gov_/', '', $node->bundle());
      $lat = $node->hasField("field_{$short}_lat") ? $node->get("field_{$short}_lat")->value : NULL;
      $lng = $node->hasField("field_{$short}_lng") ? $node->get("field_{$short}_lng")->value : NULL;
      if (!is_numeric($lat) || !is_numeric($lng)) {
        continue;
      }
      $url = $node->toUrl()->toString();
      $points[] = ['lat' => (float) $lat, 'lng' => (float) $lng, 'title' => $node->label(), 'url' => $url];
      $items[] = ['#type' => 'link', '#title' => $node->label(), '#url' => $node->toUrl()];
    }
    return [
      'map' => [
        '#markup' => '<div id="gov-map" style="height:480px" role="img" aria-label="' . $this->t('Map showing @count places. The same places are listed below the map.', ['@count' => count($points)]) . '"></div>',
        '#attached' => ['library' => ['gov_maps/map'], 'drupalSettings' => ['govMap' => $points]],
      ],
      'list' => ['#theme' => 'item_list', '#title' => $this->t('Places on this map'), '#items' => $items],
      '#cache' => ['tags' => ['node_list']],
    ];
  }

}
