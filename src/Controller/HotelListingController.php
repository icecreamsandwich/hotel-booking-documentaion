<?php

namespace Drupal\dpr_hotel_booking\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;
use Drupal\node\Entity\Node;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\Core\Url;
use Drupal\webform\Entity\WebformOptions;
use \Drupal\Component\Utility\Xss;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\RedirectResponse;



class HotelListingController extends ControllerBase
{

  protected $tempStore;

  public function __construct(PrivateTempStoreFactory $temp_store_factory)
  {
    $this->tempStore = $temp_store_factory->get('dpr_hotel_booking');
  }

  /**
   * Displays a list of hotels based on query parameters.
   */
  public function listHotels(Request $request)
  {
    $checkin = $request->query->get('checkin');
    $checkout = $request->query->get('checkout');
    $adults = (int) $request->query->get('adults');
    $childs = (int) $request->query->get('childs');
    $infants = (int) $request->query->get('infants');
    $rooms = (int) $request->query->get('rooms');

    $data = [
      'checkin' => $request->query->get('checkin'),
      'checkout' => $request->query->get('checkout'),
      'nights' => (new \DateTime($request->query->get('checkout')))->diff(new \DateTime($request->query->get('checkin')))->days,
      'adults' => (int) $request->query->get('adults'),
      'childs' => (int) $request->query->get('childs'),
      'infants' => (int) $request->query->get('infants'),
      'guests' => (int) $request->query->get('adults') + (int) $request->query->get('childs') + (int) $request->query->get('infants'),
      'rooms' => (int) $request->query->get('rooms'),
    ];

    $this->tempStore->set('booking_data', $data);

    //Days between checkin and checkout
    $date1 = new \DateTime($checkin);
    $date2 = new \DateTime($checkout);
    $interval = $date1->diff($date2);
    $nights = $interval->days;

    //Add adults + childrens and infants to get total guests
    $guests = $adults + $childs + $infants;

    if (!$checkin || !$checkout || !$guests) {
      return ['#markup' => '<p>Please select dates and guests.</p>'];
    }

    $hotel_ids = \Drupal::entityQuery('node')
      ->accessCheck(TRUE)
      ->condition('type', 'hotel')
      ->condition('status', 1)
      ->condition('field_maximum_guests', $guests, '>=')
      // ->condition('field_available_from', $checkin, '<=')
      // ->condition('field_available_to', $checkout, '>=')
      ->execute();

    $nodes = Node::loadMultiple($hotel_ids);
    $hotels = [];

    foreach ($nodes as $node) {
      $image_url = NULL;

      if (!$node->get('field_banner')->isEmpty()) {
        /** @var \Drupal\media\Entity\Media $media */
        $media = $node->get('field_banner')->entity;

        if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
          /** @var \Drupal\file\Entity\File $file */
          $file = $media->get('field_media_image')->entity;

          if ($file) {
            $image_url = \Drupal::service('file_url_generator')
              ->generateAbsoluteString($file->getFileUri());
          }
        }
      }
      //Add request params to hotel as a query string for further use
      $request_params = [
        'checkin' => $checkin,
        'checkout' => $checkout,
        'adults' => $adults,
        'childs' => $childs,
        'infants' => $infants,
        'rooms' => $rooms,
      ];

       // Get the lowest price for the hotel from available rooms
       // This can be used for displaying starting from price on listing page
        $availability = \Drupal::service('dpr_hotel_booking.room_availability')->getAvailability([
          'hotel_id' => $node->get('field_hotel_id')->value,
          'adults' => (int) $adults,
          'children' => (int) $childs,
          'rooms' => (int) $rooms,
          'checkin' => $checkin,
          'checkout' => $checkout,
        ]);

        //get the lowest price
        $lowest_price = NULL; 
        if(!empty($availability)){
            $rates = \Drupal::service('dpr_hotel_booking.room_availability')->normalizeRatesFromAvailability($availability);
            if (!empty($rates)) {
              foreach ($rates as $rate) {
                if ($lowest_price === NULL || $rate['amount'] < $lowest_price) {
                  $lowest_price = $rate['amount'];
                }
              }
            }
        }

      $hotels[] = [
        'request_params' => $request_params,
        'id' => $node->id(),
        'title' => $node->label(),
        'description' => $node->body->summary
          ?: text_summary($node->body->value, NULL, 150),
        'image' => $image_url,
        'lowest_price' => $lowest_price,
      ];
    }

    $current_route = \Drupal::routeMatch()->getRouteName();
    return [
      '#theme' => 'hotel_listing',
      '#hotels' => $hotels,
      '#nights' => $nights,
      '#guests' => $guests,
      '#rooms' => $rooms,
      '#current_route' => $current_route,
      '#back_url' => '/hotel-booking',
      '#attached' => [
        'library' => [
          'dpr_hotel_booking/hotel_search',
        ],
      ],
      '#cache' => [
        'contexts' => ['url.query_args'],
        'tags' => ['node_list:hotel'],
      ],
    ];
  }

  /**
   * Displays a list of rooms for a specific hotel based on query parameters.
   */
  public function listRooms(Request $request)
  {
    $hotel_id = $request->query->get('hotelId');
    if (!$hotel_id) {
      throw new \InvalidArgumentException('Hotel ID missing');
    }

    //Get the hotel id mapping (field_hotel_id) to get the hotel rooms
    $hotel = Node::load($hotel_id);
    if (!$hotel || $hotel->getType() != 'hotel') {
      // throw new \InvalidArgumentException('Invalid Hotel ID');
       return [
        '#theme' => 'list_rooms',
        '#room_rates' => [],
        '#attached' => [
          'library' => [
            'dpr_hotel_booking/hotel_search',
          ],
        ],
      ];
    }
    $hotelName = $hotel ? $hotel->label() : '';
    $hotel_id_mapping = NULL;
    if ($hotel) {
      $hotel_id_mapping = $hotel->get('field_hotel_id')->value;
    }

    //Load Hotel Room nodes from CMS
    $room_nodes = \Drupal::entityTypeManager()
      ->getStorage('node')
      ->loadByProperties([
        'type' => 'hotel_rooms',
        'field_hotel_id' => $hotel_id_mapping,
        'status' => 1,
      ]);

    $rooms = [];
    foreach ($room_nodes as $room) {
      $room_code = trim($room->get('field_room_code')->value);
      if (!$room_code) {
        continue;
      }

      $room_features = array_map(function ($term) {
        $icon_url = NULL;
        if ($term->hasField('field_feature_image') && !$term->get('field_feature_image')->isEmpty()) {
          $file = $term->get('field_feature_image')->entity;
          if ($file) {
            $icon_url = \Drupal::service('file_url_generator')->generateAbsoluteString($file->getFileUri());
          }
        }
        return [
          'label' => $term->label(),
          'icon' => $icon_url,
        ];
      }, $room->get('field_room_features')->referencedEntities());

      $rooms[$room_code] = [
        'id' => $room->id(),
        'title' => $room->label(),
        'description' => $room->get('field_detailed_description')->value,
        'image' => $room->get('field_room_image')->entity ?? null,
        'features' => $room_features,
        'views' => $room->get('field_room_views')->referencedEntities(),
      ];
    }

    $booking_data = $this->tempStore->get('booking_data');
    $booking_data['hotel_id'] = $hotel_id;
    $this->tempStore->set('booking_data', $booking_data);

    //Fetch rates from API based on availability
    $availability = \Drupal::service('dpr_hotel_booking.room_availability')->getAvailability([
      'hotel_id' => $hotel_id_mapping,
      'adults' => (int) $booking_data['adults'],
      'children' => (int) $booking_data['childs'],
      'rooms' => (int) $booking_data['rooms'],
      'checkin' => $booking_data['checkin'],
      'checkout' => $booking_data['checkout'],
    ]);

    if (empty($availability)) {
      return [
        '#theme' => 'list_rooms',
        '#room_rates' => [],
        '#attached' => [
          'library' => [
            'dpr_hotel_booking/hotel_search',
          ],
        ],
      ];
    }


    $rates = \Drupal::service('dpr_hotel_booking.room_availability')->normalizeRatesFromAvailability($availability);
    $room_rates = [];
    foreach ($rates as $rate) {
      $code = trim($rate['room_code']);

      if (empty($code)) {
        continue;
      }

      $room_rates[$code]['room'] = $rooms[$code];
      $room_rates[$code]['rates'][] = $rate;
    }

    if (!$hotel->get('field_banner')->isEmpty()) {
      /** @var \Drupal\media\Entity\Media $media */
      $media = $hotel->get('field_banner')->entity;

      if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
        /** @var \Drupal\file\Entity\File $file */
        $file = $media->get('field_media_image')->entity;

        if ($file) {
          $image_url = \Drupal::service('file_url_generator')
            ->generateAbsoluteString($file->getFileUri());
        }
      }
    }

    //Append hotel name and image to booking data
    $booking_data['hotel_name'] = $hotelName;
    $booking_data['hotel_image'] = $image_url ?? NULL;
    $this->tempStore->set('booking_data', $booking_data);

    $query = [
      'checkin' => $booking_data['checkin'],
      'checkout' => $booking_data['checkout'],
      'adults' => $booking_data['adults'],
      'childs' => $booking_data['childs'],
      'infants' => $booking_data['infants'],
      'rooms' => $booking_data['rooms'],
      'guests' => $booking_data['guests'],
      'nights' => (new \DateTime($booking_data['checkout']))->diff(new \DateTime($booking_data['checkin']))->days,
    ];

    $back_url = Url::fromRoute('dpr_hotel_booking.hotel_listing', [], [
      'query' => $query,
    ])->toString();

    $current_route = \Drupal::routeMatch()->getRouteName();

    return [
      '#theme' => 'list_rooms',
      '#guests' => (int) ($booking_data['guests']),
      '#rooms' => (int) ($booking_data['rooms']),
      '#nights' => (new \DateTime($booking_data['checkout']))->diff(new \DateTime($booking_data['checkin']))->days,
      '#room_rates' => $room_rates,
      '#hotel_name' => $booking_data['hotel_name'],
      '#current_route' => $current_route,
      '#back_url' => $back_url,
      '#attached' => [
        'library' => [
          'dpr_hotel_booking/hotel_search',
        ],
      ],
    '#cache' => [
        'contexts' => ['session'],
        'max-age' => 0,
      ],
    ];
  }

  public function guestCheckout()
  {
      $language = \Drupal::languageManager()->getCurrentLanguage()->getId();
      $countryLists = WebformOptions::load('country_lists');
      $countries = $countryLists->getOptions() ?: [];

      $countryPhoneCode = WebformOptions::load('country_phone_code');
      $country_phone_code = $countryPhoneCode->getOptions() ?: [];
      $uid = \Drupal::currentUser()->id();
    
    //For Okta
    if($uid) {    
      $user = !empty($uid)? User::load($uid) : null; 
      $crm_id = !$user->get('field_crm_id')->isEmpty() ? $user->get('field_crm_id')->value : '';
      $oktaId = \Drupal::currentUser()->getAccountName();
      \Drupal::logger('vgs_guest_checkout')->info('OktaId: ' . $oktaId);
      $email = \Drupal::service('dhe_okta_integration.openid_connect_service')->getEmail($oktaId);
      \Drupal::logger('vgs_guest_checkout')->info('Email: ' . $email);
    
      $account = json_decode(\Drupal::service('dpr_vgs.account')->searchAccount($email, $language)->getContent());
      $accountId = !empty($account->AccountId) ? $account->AccountId : NULL;
      if (empty($accountId) && $crm_id != '') {
        $app_to_salesforce = \Drupal::service('dhe_okta_integration.openid_connect_service');
        $salesforce_response = $app_to_salesforce->personalInfoToSalesforce($crm_id);
        $salesforce_response = json_decode($salesforce_response, TRUE);  
        $data = isset($salesforce_response['compositeResponse'][0]['body'])? $salesforce_response['compositeResponse'][0]['body'] : ''; 

        $firstName = !empty($data['FirstName']) ? $data['FirstName'] : '';
        $lastName = !empty($data['LastName']) ? $data['LastName'] : '';
        $phone = !empty($data['Phone']) ? $data['Phone'] : '';
        $phone_code = !empty($data['Country_Code__c']) ? $data['Country_Code__c'] : '';
        $phone_code = str_replace('+', '', $phone_code);
        $country = !empty($data['Residence_Country__c']) ? $data['Residence_Country__c'] : '';
        $country = array_search($country, $countries);


        $user = (object) [
          'firstname' => Xss::filter($firstName),
          'lastname' => Xss::filter($lastName),
          'email' => $email,
          'phone' => $phone,
          'phone_code' => $phone_code,
          'country' => !empty($country) && $country != 'OTHER' ? Xss::filter($country) : ''
        ];
        
        $account = json_decode(\Drupal::service('dpr_vgs.account')->saveAccount2($user, $language)->getContent());
        $accountId = !empty($account->AccountId) ? $account->AccountId : NULL;
        if (empty($accountId)) {
          $msg = $account->message ?? $this->t('Failed to create account. Please try again.', [], ['langcode' => $language]);
          \Drupal::messenger()->addError($msg);
          $url = Url::fromRoute('<front>')->toString();
          return new RedirectResponse($url);
        }else{
          \Drupal::logger('vgs_guest_checkout')->info('Account created in VGS with AccountId: ' . $accountId);
          $url = Url::fromRoute('dpr_hotel_booking.booking_payment')->toString();
          return new RedirectResponse($url);
        }
      }
      //We are managing a different cart for Hotel booking , so no need to associate park booking cart to user(05.02.26).

      // $setOwnerAccount = json_decode(\Drupal::service('dpr_vgs.account')->setOwnerAccount($shopcartid, $accountId, NULL, $language)->getContent());
      // if (isset($setOwnerAccount->statusCode) && $setOwnerAccount->statusCode != 1000) {
      //   $msg = $this->t('Failed to set the owner account with the shopping cart. Please try again. ', [], ['langcode' => $language]);
      //   \Drupal::messenger()->addError($msg);
      //   $url = Url::fromRoute('<front>')->toString();
      //   return new RedirectResponse($url);
      // }
      // else {
      //   $url = Url::fromRoute('dpr_hotel_booking.booking_payment')->toString();
      //   return new RedirectResponse($url);
      // }
    }

    $current_route = \Drupal::routeMatch()->getRouteName();
    $cart = $this->tempStore->get('room_cart');
    $subtotal = (float) ($cart['subtotal'] ?? 0);
    $vat = round($subtotal * 0.05, 2);
    $grand_total = $subtotal + $vat;

    $back_url = Url::fromRoute('dpr_hotel_booking.booking_summary', [])->toString();
    $booking_data = $this->tempStore->get('booking_data');
    return [
      '#theme' => 'booking_guest_checkout',
      '#countries' => $countries,
      '#country_phone_code' => $country_phone_code,
      '#language' => $language,
      '#logged_user' => $uid,
      '#grand_total' => $grand_total,
      '#current_route' => $current_route,
      '#back_url' => $back_url,
      '#guests' => (int) ($booking_data['guests']),
      '#rooms' => (int) ($booking_data['rooms']),
      '#nights' => (new \DateTime($booking_data['checkout']))->diff(new \DateTime($booking_data['checkin']))->days,
      '#attached' => [
        'library' => [
          'dpr_hotel_booking/hotel_search',
        ],
      ],
    ];
  }

  /**
   * Send Guest Checkout Data to CRM
   */
  function guestCheckoutCRM(Request $request) {
    $requestData = json_decode($request->getContent(), TRUE);

    \Drupal::logger('dpr_hotel_booking')->notice('Guest VGS Checkout Data: @data', [
      '@data' => print_r($requestData, TRUE),
    ]);
      if($requestData && !empty($requestData)){
        $firstName = $requestData['firstName'] ?? '';
        $lastName = $requestData['lastName'] ?? '';
        $email = $requestData['email'] ?? '';
        $country_of_residence = $requestData['country'] ?? '';
        $country_code = $requestData['phone_code'] ?? '';
        $phonenumber = $requestData['phone_number'] ?? '';
        $consent_statement = $requestData['consent_statement'] ? TRUE : FALSE;
        $checkout_receive_updates = $requestData['receive_updates'] ? TRUE : FALSE;
        //Send data to salesforce
        $countryName = !empty($country_of_residence) ? \Drupal::service('dpr_vgs.product')->getCountryNameByCodeSalesforce($country_of_residence) : '';
        $crmUserData = (object) [
          'firstname' => $firstName,
          'lastname' => $lastName,
          'email' => $email,
          'country' => !empty($countryName) ? $countryName : '',
          'consent_statement' => $consent_statement,
          'country_code' => $country_code,
          'phonenumber' => $phonenumber,
        ];

        $crmUserData->consent_statement = $consent_statement;
        $crmUserData->checkout_receive_updates = $checkout_receive_updates;

        $moduleHandler = \Drupal::service('module_handler');
        if ($moduleHandler->moduleExists('dpr_salesforce')) {
          // Data Send To CRM
          if (!empty($checkout_receive_updates)) { //!empty($consent_statement) ||  
            \Drupal::logger('dpr_hotel_booking')->notice('Guest VGS Checkout - Sending data to CRM: <pre>' . print_r($crmUserData, TRUE) . '</pre>');
            if (\Drupal::service('dpr_salesforce.salesforce')->checkoutDataCRM($crmUserData)) {
              \Drupal::logger('dpr_hotel_booking')->notice('Data sent to CRM successfully.');
            }
          }
        }
      }
      $result['statusCode'] = 1000;
      return new JsonResponse($result);
  }


  /**
   * Fetch Terms & Conditions for a specific room and return as JSON response.
    * This will be used to display T&C in a modal on frontend when user clicks on "Terms & Conditions" link for a room. The room ID will be passed as a parameter to
   */
  public function getTerms($room_id) {
    $node = Node::load($room_id);
    if (!$node || !$node->hasField('field_terms_condition')) {
      return new JsonResponse([
        'status' => 'error',
        'message' => $this->t('Terms & Conditions not available.')
      ]);
    }
    $field = $node->get('field_terms_condition')->view([
      'label' => 'hidden',
      'type' => 'text_default',
    ]);
    $terms_rendered = \Drupal::service('renderer')->renderPlain($field);
    return new JsonResponse([
      'status' => 'success',
      'content' => $terms_rendered,
    ]);
  }

  /**
   * Update booking details in tempstore when user modifies the search criteria from the modify search popup on list rooms page.
   */

  public function updateTempstore(Request $request) {
    $data = json_decode($request->getContent(), TRUE);

    if (empty($data['checkin']) || empty($data['checkout'])) {
      return new JsonResponse([
        'status' => 'error',
        'message' => 'Missing dates',
      ], 400);
    }

    $checkin = new \DateTime($data['checkin']);
    $checkout = new \DateTime($data['checkout']);

    $booking_data = [
      'checkin'  => $data['checkin'],
      'checkout' => $data['checkout'],
      'nights'   => $checkout->diff($checkin)->days,
      'adults'   => (int) $data['adults'],
      'childs'   => (int) $data['childs'],
      'infants'  => (int) $data['infants'],
      'guests'   => (int) $data['adults']
                  + (int) $data['childs']
                  + (int) $data['infants'],
      'rooms'    => (int) $data['rooms'],
    ];

    $this->tempStore->set('booking_data', $booking_data);

    //Clear drupal cache
    \Drupal::service('cache.render')->invalidateAll();
    
    return new JsonResponse([
      'status' => 'success',
      'booking_data' => $booking_data,
    ]);
  }

}
