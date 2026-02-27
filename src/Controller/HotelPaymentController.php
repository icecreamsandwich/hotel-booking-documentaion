<?php

namespace Drupal\dpr_hotel_booking\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Exception;
use Drupal\Component\Serialization\Json;
use GuzzleHttp\Client;
use Drupal\Core\Url;


class HotelPaymentController extends ControllerBase
{

  protected $tempStore;

  public function __construct(PrivateTempStoreFactory $temp_store_factory)
  {
    $this->tempStore = $temp_store_factory->get('dpr_hotel_booking');
  }

  /**
   * Renders the payment page.
   */
  public function paymentPage()
  {

    $booking_data = $this->tempStore->get('booking_data');
    $config = \Drupal::config('ni_payments.ni_payments_general_config_settings');
    $apiKey = !empty($config->get('ni_api_key')) ? $config->get('ni_api_key') : null;
    $webHostApiKey = !empty($config->get('ni_web_host_api_key')) ? $config->get('ni_web_host_api_key') : null;
    $apiOutlet = !empty($config->get('ni_outlets_key')) ? $config->get('ni_outlets_key') : null;

    \Drupal::logger('dpr_hotel_booking')->notice('Payment Page - API Key: @apiKey, Web Host API Key: @webHostApiKey, Outlet: @apiOutlet', [
      '@apiKey' => $apiKey,
      '@webHostApiKey' => $webHostApiKey,
      '@apiOutlet' => $apiOutlet,
    ]);

    $vgsModulePath = \Drupal::moduleHandler()->getModule('dpr_vgs')->getPath();
    $current_route = \Drupal::routeMatch()->getRouteName();

    $cart = $this->tempStore->get('room_cart');
    if (!empty($cart)){
      $subtotal = (float) ($cart['subtotal'] ?? 0);
      $vat = round($subtotal * 0.05, 2);
      $grand_total = $subtotal + $vat;
    }

    $back_url = Url::fromRoute('dpr_hotel_booking.guest_checkout', [])->toString();

    $build = [
      '#theme' => 'booking_payment',
      '#checkin' => $booking_data['checkin'],
      '#checkout' => $booking_data['checkout'],
      '#nights' => $booking_data['nights'],
      '#guests' => $booking_data['guests'],
      '#rooms' => $booking_data['rooms'],
      '#back_url' => $back_url,
      '#vgs_module_path' => $vgsModulePath,
      '#current_route' => $current_route,
      '#grand_total' => $grand_total ?? 0,
      '#attached' => [
        'library' => [
          'dpr_hotel_booking/hotel_search',
          'dpr_hotel_booking/ngenius_sdk',
          'dpr_hotel_booking/booking_payment',
          'dpr_vgs/modal_library',
        ],
      ],
    ];
    $build['#attached']['drupalSettings']['apiKey'] = $apiKey;
    $build['#attached']['drupalSettings']['webHostApiKey'] = $webHostApiKey;
    $build['#attached']['drupalSettings']['apiOutlet'] = $apiOutlet;

    $build['#cache']['max-age'] = 0;

    return $build;
  }


  /**
   * Authorize NI payment
   */
  public function authPayment(Request $request)
  {
    $requestData = json_decode($request->getContent(), TRUE);
    \Drupal::logger('dpr_hotel_booking_ni')->notice('Authorize Payment Data: @data', [
      '@data' => print_r($requestData, TRUE),
    ]);

    $config = \Drupal::config('ni_payments.ni_payments_general_config_settings');
    $outlets_key = $config->get('ni_outlets_key');
    $transactions_base_url = $config->get('ni_transactions_base_url');
    $base_url = $transactions_base_url . $outlets_key . '/orders';
    $language = \Drupal::languageManager()->getCurrentLanguage()->getId();
    $redirectUrl = $base_url . '/' . $language . '/payment-summary';
    $faiedRedirectUrl = $base_url . '/' . $language . '/payment-summary?status=9';

    $postData = new \StdClass();
    $postData->action = "AUTH";
    $postData->amount = new \StdClass();
    $postData->amount->currencyCode = "AED";
    $postData->amount->value = round($requestData['totalAmount']) * 100 ?? 0;
    $postData->reference = 'DPR-' . time();
    $postData->merchantAttributes = new \StdClass();
    // // $postData->merchantAttributes->redirectUrl = $redirectUrl;
    // // $postData->merchantAttributes->cancelUrl = $faiedRedirectUrl;
    // $postData->merchantAttributes->cancelText = $this->t('Continue to site');
    $postData->merchantAttributes->skipConfirmationPage = true;

    $parkValue = !empty($requestData['isPark']) ? $requestData['isPark'] : 0;
    $sessionId = !empty($requestData['sessionId']) ? $requestData['sessionId'] : '';
    $response =  \Drupal::service('dpr_ni_payments.payment')->pay($sessionId, $postData, $parkValue);

    \Drupal::logger('dpr_hotel_booking_ni')->notice('Authorize Payment Response Body: @body', [
      '@body' => print_r($response, TRUE),
    ]);

    $result['orderReference'] = isset($response->orderReference) ? $response->orderReference : '';
    $result['data'] = json_encode($response);
    $result['card'] = isset($response->paymentMethod->name) && !empty($response->paymentMethod->name) ? strtolower($response->paymentMethod->name) : '';
    $result['statusCode'] = 1000;

    return new JsonResponse($result);
  }

  /**
   * Initialize NI payment for non credit card payments
   */
  public function initPayment(Request $request){
      $requestData = json_decode($request->getContent(), TRUE);
      \Drupal::logger('dpr_hotel_booking_ni')->notice('Capture Payment Data: @data', [
        '@data' => print_r($requestData, TRUE),
      ]);
      $orderReference = !empty($requestData['orderReference']) ? $requestData['orderReference'] : '';
      \Drupal::logger('dpr_hotel_booking_ni')->notice('Capture Payment - Order Reference: @orderRef, Payment Reference: @paymentRef', [
        '@orderRef' => $orderReference,
      ]); 
      $config = \Drupal::config('ni_payments.ni_payments_general_config_settings');
      $outlets_key = $config->get('ni_outlets_key');
      $transactions_base_url = $config->get('ni_transactions_base_url');
      $base_url = $transactions_base_url . $outlets_key . '/orders';
      $language = \Drupal::languageManager()->getCurrentLanguage()->getId();
      // $redirectUrl = $base_url . '/' . $language . '/booking/confirmation';
      // $redirectUrl = $base_url . '/' . $language . '/payment-summary';
      // $faiedRedirectUrl = $base_url . '/' . $language . '/payment-summary?status=9';
      // $successUrl = $base_url . '/' . $language . '/booking/confirmation';

      // $redirectUrl = \Drupal::request()->getSchemeAndHttpHost() . '/' . $language . '/booking/confirmation';
      $redirectUrl = $base_url . '/' . $language . '/payment-summary';
      $failedRedirectUrl = \Drupal::request()->getSchemeAndHttpHost() . '/' . $language . '/payment-summary?status=9';  

      $postData = new \StdClass();
      $postData->action = "SALE";
      $postData->emailAddress = $requestData['email'] ?? '';
      $postData->amount = new \StdClass();
      $postData->amount->currencyCode = "AED";
      $postData->amount->value = round($requestData['totalAmount']) * 100 ?? 0;
      $postData->reference = 'DPR-' . time();
      $postData->merchantAttributes = new \StdClass();

      // $postData->merchantAttributes->redirectUrl = $redirectUrl;
      $postData->merchantAttributes->redirectUrl = \Drupal::request()->getSchemeAndHttpHost() . '/' . $language . '/booking/confirmation';;
      $postData->merchantAttributes->cancelUrl = $failedRedirectUrl;
      $postData->merchantAttributes->cancelText = $this->t('Continue to site');
      $postData->merchantAttributes->skipConfirmationPage = true;
      // if (!empty($resp->shopcart->ShipAccountEmail) && isset($resp->shopcart->ShipAccountEmail)) {
      //   $postData->merchantAttributes->giftEmail = !empty($resp->shopcart->ShipAccountEmail) && isset($resp->shopcart->ShipAccountEmail) ? $resp->shopcart->ShipAccountEmail : null;
      //   $postData->merchantAttributes->giftEnabeld = 1;
      // }
      $output =  \Drupal::service('dpr_ni_payments.payment')->createOrder($postData, ''); //$parkValue
      \Drupal::logger('createOrderInitiatePayment')->notice(json_encode($output));

      if (!empty($output)) {
        $payment_link = (isset($output->_links->payment->href)) ? $output->_links->payment->href : '';
        $result['statusCode'] = 1000;
        $result['message'] = $this->t('Payment link has been generated. Kindly avoid refreshing or closing the browser!', [], ['langcode' => $language]);
        $result['data'] = $output;
        $result['redirectUrl'] = $payment_link;
      } else {
        \Drupal::logger('createOrderInitiatePayment')->error(json_encode($output));
      }
       return new JsonResponse($result);
    }
   
  /**
   * Capture NI payment
   * This will complete the payment after authorization
   */
  public function capturePayment(Request $request){
    $requestData = json_decode($request->getContent(), TRUE);
    \Drupal::logger('dpr_hotel_booking_ni')->notice('Capture Payment Data: @data', [
      '@data' => print_r($requestData, TRUE),
    ]);
    $orderReference = !empty($requestData['orderReference']) ? $requestData['orderReference'] : '';
    \Drupal::logger('dpr_hotel_booking_ni')->notice('Capture Payment - Order Reference: @orderRef, Payment Reference: @paymentRef', [
      '@orderRef' => $orderReference,
    ]); 

    $config = \Drupal::config('ni_payments.ni_payments_general_config_settings');
    $outlets_key = $config->get('ni_outlets_key');
    $transactions_base_url = $config->get('ni_transactions_base_url');
    $base_url = $transactions_base_url . $outlets_key . '/orders';
    $language = \Drupal::languageManager()->getCurrentLanguage()->getId();
    $redirectUrl = $base_url . '/' . $language . '/payment-summary';
    $faiedRedirectUrl = $base_url . '/' . $language . '/payment-summary?status=9';

    $postData = new \StdClass();
    $postData->action = "PURCHASE";
    $postData->emailAddress = $requestData['email'] ?? '';
    $postData->amount = new \StdClass();
    $postData->amount->currencyCode = "AED";
    $postData->amount->value = round($requestData['totalAmount']) * 100 ?? 0;
    $postData->reference = 'DPR-' . time();
    $postData->merchantAttributes = new \StdClass();
    // // $postData->merchantAttributes->redirectUrl = $redirectUrl;
    // // $postData->merchantAttributes->cancelUrl = $faiedRedirectUrl;
    // $postData->merchantAttributes->cancelText = $this->t('Continue to site');
    $postData->merchantAttributes->skipConfirmationPage = true;
    $parkValue = !empty($requestData['isPark']) ? $requestData['isPark'] : 0;
    $capturePaymentResp =  \Drupal::service('dpr_ni_payments.payment')->createOrder($postData, $parkValue);
    // Add Create Order Log
    \Drupal::logger('capturePaymentResponse')->notice(json_encode($capturePaymentResp));
    if (!empty($capturePaymentResp)) {
      $result['state'] = (isset($capturePaymentResp->state) ? $capturePaymentResp->state : '');
      $result['data'] = json_encode($capturePaymentResp);
      $result['statusCode'] = 1000;
    }
    return new JsonResponse($result);
  }

  public function getAuthTokenHotel(){
    $config = \Drupal::config('ni_payments.ni_payments_general_config_settings');
    try {

      $requestData = [
        'grant_type' => 'client_credentials'
      ];

      $requestJson = Json::encode($requestData);
      $httpClient = new Client();
      $request = $httpClient->post($config->get('ni_auth_url'), [
        'headers' => [
          'accept' => 'application/vnd.ni-identity.v1+json',
          'authorization' => 'Basic ' . $config->get('ni_api_key'),
          'content-type' => 'application/vnd.ni-identity.v1+json'
        ],
        'body' => $requestJson,
        'verify' => false
      ]);

      $response = $request->getBody()->getContents();
      \Drupal::logger('getAuthToken')->notice($response);
      $output = json_decode($response);
      $access_token = $output->access_token;
      return $access_token;
    } catch (\Exception $e) {
      \Drupal::logger('getAuthToken:Ex')->error($e->getMessage());
      return false;
    }
  }

}
