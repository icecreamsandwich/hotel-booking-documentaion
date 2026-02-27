<?php

namespace Drupal\dpr_hotel_booking\Services;

use Drupal\dpr_hotel_booking\Services\HttpClientService;
use Drupal\dpr_hotel_booking\Services\SynxisAuthService;
use Drupal\Core\Config\ConfigFactoryInterface;

class SynxisApiService
{

  public function __construct(
    protected HttpClientService $http,
    protected SynxisAuthService $auth,
    protected ConfigFactoryInterface $configFactory
  ) {}

  public function getRooms()
  {
    $config = $this->configFactory->get('dpr_hotel_booking.settings');
    $response = $this->http->get(
      $config->get('base_url') . $config->get('api_end_point_sync_rooms'),
      [
        'Authorization' => 'Bearer ' . $this->auth->getToken(),
        'Accept' => 'application/json',
        'Context' => $config->get('business_context'),
      ],
      [
        'chainId' => $config->get('chain_id'),
        'hotelId' => $config->get('hotel_id'),
        'view' => $config->get('view'),
      ]
    );

    return json_decode($response, TRUE);
  }
}
