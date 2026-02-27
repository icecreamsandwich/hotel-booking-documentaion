<?php

namespace Drupal\dpr_hotel_booking\Services;

use GuzzleHttp\ClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use InvalidArgumentException;

class RoomAvailabilityService {

  protected ClientInterface $httpClient;
  protected $config;

  public function __construct(ClientInterface $http_client, ConfigFactoryInterface $config_factory) {
    $this->httpClient = $http_client;
    $this->config = $config_factory->get('dpr_hotel_booking.settings');
  }

  public function getAvailability(array $params): array {

    try {
      $query = [
        'chainId' => $this->config->get('chain_id'),
        'hotelId' => $params['hotel_id'],
        'adults' => $params['adults'],
        'children' => $params['children'],
        'numRooms' => $params['rooms'] ?? 1,
        'startDate' => $params['checkin'],
        'endDate' => $params['checkout'],
        'primaryChannel' => 'web',
        'secondaryChannel' => 'web',
        'content' => 'full',
        'bookingDate' => date('Y-m-d'),
      ];
      $auth = \Drupal::service('dpr_hotel_booking.auth');


      $response = $this->httpClient->request(
        'GET',
        'https://services-i1.synxis.com/v1/api/hotel/availability',
        [
          'headers' => [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $auth->getToken(),
            'Context' => 'WBSVC',
            'Accept-Language' => 'en-US',
          ],
          'query' => $query,

          'timeout' => 60,
        ]
      );
    } catch (\Throwable $th) {
        return [];
    }
    return json_decode($response->getBody()->getContents(), true);
  }


  public function normalizeRatesFromAvailability(array $response): array {
    $rates = [];

    if (empty($response['productAvailability']['Prices']) ||
      !is_array($response['productAvailability']['Prices'])
    ) {
      return $rates;
    }

    foreach ($response['productAvailability']['Prices'] as $item) {
      if (empty($item['Available']) || empty($item['Product'])) {
        continue;
      }
      $product = $item['Product'];
      $price = $product['Prices']['Total']['Price'] ?? NULL;
      if (!$price) {
        continue;
      }

      $amountWithTax = $price['AmountWithTaxesFees']
        ?? $price['Total']['AmountWithTaxesFees']
        ?? $price['Amount']
        ?? 0;
      
      $rates[] = [
        'room_code' => $product['Room']['Code'] ?? '',
        'rate_code' => $product['Rate']['Code'] ?? '',
        'meal_plan' => $product['MealPlanList'][0]['Code'] ?? '',
        'currency' => $price['CurrencyCode'] ?? '',
        'amount' => $price['Amount'] ?? 0,
        'amount_with_tax' => $amountWithTax,
        'amount_pay_now' => $price['AmountPayableNow'] ?? 0,
        'inventory' => $item['AvailableInventory'] ?? 0,
        'refundable' => !empty($product['CancelPolicy']),
      ];
    }

    \Drupal::logger('dpr_hotel_booking')->notice('Normalized @count rates from availability response.', [
      '@count' => count($rates),
    ]);

    return $rates;
}

}
