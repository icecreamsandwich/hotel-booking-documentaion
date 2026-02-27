<?php

namespace Drupal\dpr_hotel_booking\Services;

use GuzzleHttp\ClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

class SynxisReservationService {

  protected ClientInterface $httpClient;
  protected $config;

  public function __construct(
    ClientInterface $http_client,
    ConfigFactoryInterface $config_factory
  ) {
    $this->httpClient = $http_client;
    $this->config = $config_factory->get('dpr_hotel_booking.settings');
  }

  public function createReservation(array $payload): array {
  try {
    $auth = \Drupal::service('dpr_hotel_booking.auth');
    $response = $this->httpClient->request('POST',
      'https://services-i1.synxis.com/v1/api/reservation',
      [
        'headers' => [
          'Authorization' => 'Bearer ' . $auth->getToken(),
          'Accept' => 'application/json',
          'Content-Type' => 'application/json',
          'Context' => 'WBSVC',
          'Accept-Language' => 'en-US',
        ],
        'json' => $payload,
      ]
    );
  } catch (\Throwable $th) {
    return [
      'error' => TRUE,
      'message' => $th->getMessage(),
    ];
  }
   return json_decode($response->getBody()->getContents(), TRUE); 
  }
}
