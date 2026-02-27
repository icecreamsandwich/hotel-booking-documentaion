<?php

namespace Drupal\dpr_hotel_booking\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;
use Drupal\node\Entity\Node;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\Core\Url;


class HotelBookingController extends ControllerBase
{

  protected $tempStore;

  public function __construct(PrivateTempStoreFactory $temp_store_factory)
  {
    $this->tempStore = $temp_store_factory->get('dpr_hotel_booking');
  }

  /**
   * Booking Summary Page
   */
  public function bookingSummary(Request $request)
  {
    $booking_data = $this->tempStore->get('booking_data');

    if (empty($booking_data)) {
      throw new \InvalidArgumentException('Booking data not found.');
    }
    $cart = $this->tempStore->get('room_cart');

    if (empty($cart) || empty($cart['items'])) {
      throw new \InvalidArgumentException('No room selected.');
    }

    $subtotal = (float) ($cart['subtotal'] ?? 0);
    $vat = round($subtotal * 0.05, 2);
    $grand_total = $subtotal + $vat;

    $selected_room_name = '';
    foreach ($cart['items'] as $item) {
      $selected_room_name = $item['room_name'];
      break;
    }

    $current_route = \Drupal::routeMatch()->getRouteName();
    $back_url = Url::fromRoute('dpr_hotel_booking.list_rooms', [], [
      'query' => ['hotelId' => $booking_data['hotel_id']],
    ])->toString();

    return [
      '#theme' => 'hotel_booking_summary',
      // Booking context
      '#hotel_name' => $booking_data['hotel_name'],
      '#hotel_image' => $booking_data['hotel_image'] ?? NULL,
      '#checkin' => $booking_data['checkin'],
      '#checkout' => $booking_data['checkout'],
      '#nights' => $booking_data['nights'],
      '#guests' => $booking_data['guests'],
      '#rooms' => $booking_data['rooms'],
      '#room_name' => $selected_room_name,
      // Cart / pricing
      '#cart_items' => $cart['items'],
      '#subtotal' => $subtotal,
      '#total_before_tax' => $subtotal,
      '#vat' => $vat,
      '#grand_total' => $grand_total,
      // Progress bar support
      '#current_route' => $current_route,
      '#back_url' => $back_url,
      '#attached' => [
        'library' => [
          'dpr_hotel_booking/hotel_search',
        ],
      ],
      // No caching (pricing page)
      '#cache' => [
        'max-age' => 0,
      ],
    ];
  }

  /**
   * Saves the cart data to temporary storage.
   */
  public function saveCart(Request $request)
  {
    $cart = json_decode($request->getContent(), TRUE);
    if (empty($cart['items'])) {
      return new JsonResponse(['error' => 'Cart empty'], 400);
    }
    // Server normalization (safety)
    $cart['vat'] = round($cart['subtotal'] * 0.05, 2);
    $cart['grand_total'] = $cart['subtotal'] + $cart['vat'];
    $this->tempStore->set('room_cart', $cart);
    return new JsonResponse(['status' => 'ok']);
  }

  /**
   * Booking Confirmation Page
   */
  public function bookingConfirmation()
  {
    $booking = $this->tempStore->get('booking_data');
    $cart = $this->tempStore->get('room_cart');
    $confirmation = $this->tempStore->get('reservation_confirmation');

    $reservationId = $confirmation['reservations'][0]['CRS_confirmationNumber'] ?? NULL;
    $reservationStatus = $confirmation['reservations'][0]['Status'] ?? NULL;

    if ($reservationStatus == 'Confirmed') {
      $confirmation = $reservationId ? [
        'reservationId' => $reservationId,
        'details' => $confirmation,
      ] : NULL;
    }

    if (!$confirmation) {
      throw new \InvalidArgumentException('Booking confirmation data missing.');
    }

    $item = reset($cart['items']);
    // Load room node to fetch amenities (features)
    $room = Node::load($item['room_id']);
    $room_features = [];
    if ($room && $room->hasField('field_room_features')) {
      $room_features = $room->get('field_room_features')->referencedEntities();
    }
    //Get booking email, first name, last name if stored
    $booking_email = $booking['email'] ?? NULL;
    $booking_name = $booking['first_name'] . ' '. $booking['last_name'] ?? NULL;
    \Drupal::logger('dpr_hotel_booking')->notice('Booking Email: @email', ['@email' => $booking_email]);
    \Drupal::logger('dpr_hotel_booking')->notice('Booking Name: @name', ['@name' => $booking_name]);

    $booking_referenceId = $booking['reference_id'] ?? NULL;
    return [
      '#theme' => 'booking_confirmation',
      // Hotel & booking info
      '#hotel_name' => $booking['hotel_name'],
      '#hotel_image' => $booking['hotel_image'] ?? NULL,
      '#checkin' => $booking['checkin'],
      '#checkout' => $booking['checkout'],
      '#nights' => $booking['nights'],
      '#guests' => $booking['guests'],
      '#rooms' => $booking['rooms'],
      // Room info
      '#room_name' => $item['room_name'],
      '#rate_code' => $item['rate_code'],
      '#room_features' => $room_features,
      // Pricing
      '#grand_total' => $cart['grand_total'],
      '#booking_email' => $booking_email ?? '',
      '#booking_name' => $booking_name ?? '',
      '#reference_id' => $booking_referenceId ?? '',
      // Reservation confirmation
      '#confirmation' => $confirmation,
      '#attached' => [
        'library' => [
          'dpr_hotel_booking/booking_confirmation',
        ],
      ],
    ];
  }

  /**
   * Creates a reservation based on the stored booking and cart data.
   */
  public function reserve(Request $request){
    //get the guestDetails from request body: roomCart.guest = guestData; 
    $guestDetails = json_decode($request->getContent(), TRUE);
    $guestData = $guestDetails['guest'] ?? [];
    $cardDetails = $guestDetails['cardDetails'] ?? [];
    $orderReference = $guestDetails['orderReference'] ?? '';

    $booking = $this->tempStore->get('booking_data');
    $cart = $this->tempStore->get('room_cart');
    if (!$booking || !$cart || empty($cart['items'])) {
      return new JsonResponse(['error' => 'Booking incomplete'], 400);
    }
    // Extract selected room / rate
    $item = reset($cart['items']);
    // $paymentType = $guestDetails['paymentType'] ?? 'card';
    // if($paymentType != 'card'){
    //   // Non card payments are not currently supported in the synxis reservation API
    //   // if it support replace the payment details accordingly (03.02.26)
    //   $paymentDetails = [
    //             "Type" => "DirectBill",
    //             "DirectBill" => [
    //                 "AccountNumber" => $orderReference ?? '',
    //                 "ProjectNumber" => $orderReference ?? '',
    //                 "Source" => "Local"
    //             ]
    //   ];

    //  'Payments' => [
    //             'Role' => 'Primary',
    //             'Type' => 'Cash', // or 'Check'
    //         ],
    // }

    // Build reservation payload
    $payload = [
      'Chain' => [
        'Id' => (int) \Drupal::config('dpr_hotel_booking.settings')->get('chain_id'),
        // Optional but allowed if API supports it
        'Name' => 'DH Entertainment',
      ],
      'Channels' => [
        'PrimaryChannel' => ['Code' => 'WEB'],
        'SecondaryChannel' => ['Code' => 'WEB'],
      ],
      'ExternalReferenceNumber' => '8876-345',
      'Hotel' => [
        'Id' => (int) \Drupal::config('dpr_hotel_booking.settings')->get('hotel_id'),
        'Code' => 'TREXGLAMPING', // Change the hotel code dynamically.
        'Name' => $booking['hotel_name'],
      ],
      'RoomStay' => [
        'StartDate' => $booking['checkin'],
        'EndDate'   => $booking['checkout'],
        //Currently only single room booking is supported
        'NumRooms'  => $booking['rooms'], // only 1 room supported in uat.
        'GuestCount' => [
          [
            'AgeQualifyingCode' => 'Adult',
            'NumGuests' => $booking['adults'] ?? 1,
          ],
          [
            'AgeQualifyingCode' => 'Child',
            'NumGuests' => $booking['children'] ?? 0,
            //Ages of children can be added if required
            // 'Ages' => [4, 6],
          ],
        ],
        'Products' => [
          [
            'Primary' => true,
            'Product' => [
              'RoomCode' => $item['room_code'],
              'RateCode' => $item['rate_code'],
            ],
          ],
        ],
      ],
      'status' => 'Confirmed',
      'Guests' => [
        [
          'PersonName' => [
            'GivenName' => $guestData['firstName'] ?? '',
            'MiddleName' => $guestData['lastName'] ?? '',
            'Prefix' => 'Mr.',
            'Suffix' => '',
            'Surname' => $guestData['lastName'] ?? '',
            'PreferredGivenName' => $guestData['firstName'] ?? '',
            'PreferredSurname' => $guestData['lastName'] ?? '',
          ],

          'DateOfBirth' => '1990-07-05',
          'Gender' => 'Male',
          'Citizenships' => [
            [
              'CountryCode' => 'US',
              'Primary' => true,
            ],
          ],
          'Comments' => 'This is a guest comment.',
          'ContactNumbers' => [
            [
              'Code' => $guestData['country_code'] ?? '',
              'Default' => true,
              'Number' => $guestData['phone'] ?? '',
              'Role' => 'Home',
              'SortOrder' => 1,
              'Type' => 'Voice',
              'Use' => 'DayTimeContact',
            ],
          ],
          'EmailAddress' => [
            [
              'Type' => 'Primary',
              'Value' => $guestData['email'] ?? '',
              'Default' => true,
            ],
          ],

          'Locations' => [
            [
              'Address' => [
                'AddressLine' => [
                  '123 Main St',
                  'Appt. 201',
                ],
                'City' => 'Bengaluru',
                'Country' => [
                  'Code' => 'IN',
                ],
                'Default' => true,
                'PostalCode' => '523432',
                'StateProv' => [
                  'Code' => 'B',
                ],
                'Type' => 'Home',
              ],
              'Name' => 'Home Address',
            ],
          ],

          'MarketingOptIn' => true,
          //For the non-card payments, replace the 'Payments' section accordingly
          'Payments' => [
            [
              'Amount' => $cardDetails['grand_total'] ?? 0,
              'PaymentCard' => [
                'CardCode' => $cardDetails['card_code'] ?? '',
                'CardHolder' => $cardDetails['card_holder_name'] ?? 'Test user',
                'CardNumber' => $cardDetails['card_number'] ?? '',
                'CardSecurityCode' => $cardDetails['cvv'] ?? '',
                'ExpireDate' => $cardDetails['expiry_date'] ?? '',
              ],
              'Type' => 'CreditCard',
            ],
          ],
          'Role' => 'Primary',
          'SpokenLanguages' => [
            [
              'Code' => 'en',
              'Default' => true,
            ],
          ],
          'TravelDocuments' => [
            [
              'Type' => 'Passport',
              'HolderName' => $guestData['firstName'] . ' ' . $guestData['lastName'] ?? '',
              'Number' => '2999-9285820-874',
              'IssuingAuthority' => 'DOJ',
              'PlaceOfIssue' => 'Bengaluru, IN',
            ],
          ],
        ],
      ],
    ];

    \Drupal::logger('dpr_hotel_booking')->notice('Reservation Payload: @payload', [
      '@payload' => print_r(json_encode($payload), TRUE),
    ]);

    $response = \Drupal::service('dpr_hotel_booking.room_reservation')->createReservation($payload);
    // Store confirmation
    $this->tempStore->set('reservation_confirmation', $response);
    
    $booking_data = $this->tempStore->get('booking_data');
    $booking_data['email'] = $guestData['email'] ?? '';
    $booking_data['first_name'] = $guestData['firstName']  ?? '';
    $booking_data['last_name'] = $guestData['lastName'] ?? '';
    $booking_data['reference_id'] = $response['reservations'][0]['Id'] ?? NULL;
    //Append email, first name, reference id to the temp store booking data
    $this->tempStore->set('booking_data', $booking_data);

    \Drupal::logger('dpr_hotel_booking')->notice('Reservation Response: @response', [
      '@response' => print_r($response, TRUE),
    ]);

    if(isset($response['ErrorCode'])){
      return new JsonResponse([
        'error' => TRUE,
        'message' => $response['Message'] ?? 'An error occurred while creating the reservation.',
      ], 500);
    }

    $reservationId = $response['reservations'][0]['CRS_confirmationNumber'] ?? NULL;
    $reservationStatus = $response['reservations'][0]['Status'] ?? NULL;
    $referenceId = $response['reservations'][0]['Id'] ?? NULL;

    return new JsonResponse([
      'status' => $reservationStatus,
      'reservationId' => $reservationId,
      'referenceId' => $referenceId,
    ]);
  }

}
