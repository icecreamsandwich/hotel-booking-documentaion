<?php

namespace Drupal\dpr_hotel_booking\Services;

use GuzzleHttp\ClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

class HttpClientService {

  public function __construct(
    protected ClientInterface $client,
    protected ConfigFactoryInterface $configFactory
  ) {}

  public function get($url, array $headers = [], array $query = []) {
    return $this->client->get($url, [
      'headers' => $headers,
      'query' => $query,
    ])->getBody()->getContents();
  }

  public function post($url, array $headers = [], array $payload = []) {
    return $this->client->post($url, [
      'headers' => $headers,
      'json' => $payload,
    ])->getBody()->getContents();
  }

   /**
   * Raw JSON body (manual encoding).
   */
  public function postRawJson(string $url, array $headers, string $jsonBody) {
    return $this->client->post($url, [
      'headers' => $headers,
      'body' => $jsonBody,
    ])->getBody()->getContents();
  }
}
