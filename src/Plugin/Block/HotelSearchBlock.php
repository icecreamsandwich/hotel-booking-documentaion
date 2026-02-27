<?php

namespace Drupal\dpr_hotel_booking\Plugin\Block;

use Drupal\Core\Block\BlockBase;

/**
 * Provides a Hotel Search block.
 *
 * @Block(
 *   id = "dpr_hotel_search_block",
 *   admin_label = @Translation("Hotel Search Block")
 * )
 */
class HotelSearchBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    return [
      '#theme' => 'hotel_search_block',
      '#attached' => [
        'library' => [
          'dpr_hotel_booking/hotel_search',
        ],
      ],
    ];
  }

}
