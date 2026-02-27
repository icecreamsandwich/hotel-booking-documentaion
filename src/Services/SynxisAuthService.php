<?php

namespace Drupal\dpr_hotel_booking\Services;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Component\Serialization\Json;

class SynxisAuthService {

  public function __construct(
    protected HttpClientService $http,
    protected CacheBackendInterface $cache,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  public function getToken(): string {
    if ($cache = $this->cache->get('dpr_hotel_booking:synxis_token')) {
      return $cache->data;
    }

    $config = $this->configFactory->get('dpr_hotel_booking.settings');

    $requestData = [
      'GrantType' => $config->get('grant_type'),
      'UserIPAddress' => $config->get('user_ip_address'),
      'UserType' => $config->get('user_type'),
      'BusinessContext' => $config->get('business_context'),
    ];

    $requestJson = Json::encode($requestData);
    $endpoint = $config->get('base_url') . $config->get('auth_endpoint');

    $response = $this->http->postRawJson(
      $endpoint,
      [
        'Authorization' => 'Basic ' . $config->get('auth_basic_header'),
        'Content-Type' => 'application/json',
        'Cache-Control' => 'no-cache',
      ],
      $requestJson
    );

    $decoded = Json::decode($response);

    if (empty($decoded['access_token'])) {
      $this->logger->error('SynXis Auth failed', [
        'response' => $decoded,
      ]);
      throw new \RuntimeException('Failed to obtain SynXis access token.');
    }

    $this->cache->set(
      'dpr_hotel_booking:synxis_token',
      $decoded['access_token'],
      time() + 3500
    );

    return $decoded['access_token'];
  }
}
