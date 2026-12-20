<?php

declare(strict_types=1);

namespace Drupal\gov_stats\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * "By the numbers" band.
 */
#[Block(id: 'gov_stats', admin_label: new TranslatableMarkup('Facts & figures'))]
final class StatsBlock extends BlockBase {

  public function build(): array {
    return gov_stats_build();
  }

}
