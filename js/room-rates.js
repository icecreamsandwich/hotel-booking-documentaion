(function ($, Drupal, once, drupalSettings) {

  const MAX_ROOMS = 1;

  /* ======================================================
     INIT CART
  ====================================================== */

  window.roomCart = JSON.parse(localStorage.getItem('roomCart')) || {
    room_id: null,
    nights: 1,
    items: {},
    subtotal: 0,
    vat: 0,
    grand_total: 0
  };


//Reset Guest Selction and Dates on hotel-booking page
  Drupal.behaviors.resetGuestSelection = {
    attach(context) {
      once('reset-guest-selection', 'body', context).forEach(() => {
        var lang = drupalSettings.path.currentLanguage || 'en';
        let path = window.location.pathname;
        path = path.replace(new RegExp('^/' + lang + '(?=/|$)'), '');
        // Ensure path always starts with /
        if (!path.startsWith('/')) {
          path = '/' + path;
        }
        if (path === '/hotel-booking' || path.startsWith('/hotel-booking/')) {
          localStorage.removeItem('hotel_search');
          localStorage.removeItem('roomCart');
          localStorage.removeItem('guestCheckout');
        }
      });
    }
  };

// Reset roomCart and guestCheckout on specific pages
  Drupal.behaviors.resetRoomCart = {
    attach(context) {
      once('reset-room-cart', 'body', context).forEach(() => {
          //get current language path
          var lang = drupalSettings.path.currentLanguage || 'en';
          // Current path
          let path = window.location.pathname;
          // Normalize: remove leading / and langcode
          path = path.replace(new RegExp('^/' + lang + '(?=/|$)'), '');
          // Ensure path always starts with /
          if (!path.startsWith('/')) {
            path = '/' + path;
          }

          const resetPaths = [
            '/booking/confirmation'
          ];
          const shouldReset = resetPaths.some(resetPath =>
            path === resetPath || path.startsWith(resetPath + '/')
          );
          if (!shouldReset) {
            return;
          }

        localStorage.removeItem('roomCart');
        localStorage.removeItem('guestCheckout');
        window.roomCart = {
          room_id: null,
          nights: 1,
          items: {},
          subtotal: 0,
          vat: 0,
          grand_total: 0
        };
      });
    }
  };

  /* ======================================================
     HELPERS
  ====================================================== */

  function getTotalSelectedRooms() {
    let total = 0;
    Object.values(roomCart.items).forEach(item => {
      total += item.qty;
    });
    return total;
  }

  function updateRoomUIState() {
    const total = getTotalSelectedRooms();

    if (total >= MAX_ROOMS) {
      $('.room-card').not('.is-selected')
        .addClass('is-disabled');
    } else {
      $('.room-card')
        .removeClass('is-disabled');
    }
  }

  function clearRoomSelectionIfEmpty() {
    if (getTotalSelectedRooms() === 0) {
      $('.room-card')
        .removeClass('is-selected is-disabled');
      roomCart.room_id = null;
    }
  }

  /* ======================================================
     ROOM CART BEHAVIOR
  ====================================================== */

  Drupal.behaviors.roomCart = {
    attach(context) {

      // Toggle rates panel
       once('rateToggle', '.room-card', context).forEach(card => {
        const $card = $(card);
        const $panel = $card.find('.room-rates-panel');
        const $btn = $card.find('.toggle-rates-btn');

        // Initial state (panel is open)
        $panel.show();
        $btn.text(Drupal.t('Hide'));

        $btn.on('click', function (e) {
          e.preventDefault();
          if ($panel.is(':visible')) {
            $panel.slideUp(500);
            $btn.text(Drupal.t('Show'));
          } else {
            $panel.slideDown(500);
            $btn.text(Drupal.t('Hide'));
          }
        });
      });

      // Qty buttons
      once('qtyButtons', '.rate-row', context).forEach(row => {
        const $row = $(row);

        $row.find('.qty-plus').on('click', function () {
          const $roomCard = $(this).closest('.room-card');
          selectRoom($roomCard);
          updateQty($row, 1);
        });

        $row.find('.qty-minus').on('click', function () {
          updateQty($row, -1);
        });
      });
    }
  };

  /* ======================================================
     QTY UPDATE
  ====================================================== */

  function updateQty($row, delta) {
    const rateCode = $row.data('rate-code');
    const roomCode = $row.data('room-code');
    const roomId   = $row.data('room-id');
    const roomName = $row.data('room-name');
    const price    = parseFloat($row.data('price'));
    const nights   = parseInt($('#booking-nights').data('nights'), 10) || 1;

    roomCart.nights = nights;

    let item = roomCart.items[rateCode] || {
      room_id: roomId,
      rate_code: rateCode,
      room_code: roomCode,
      room_name: roomName,
      price: price,
      qty: 0
    };

    // Prevent selecting more than allowed rooms
    if (delta > 0 && getTotalSelectedRooms() >= MAX_ROOMS && item.qty === 0) {
      toastr.warning(
        Drupal.t('Can not select more than @count room.', {
          '@count': MAX_ROOMS
        })
      );
      return;
    }

    item.qty = Math.max(0, item.qty + delta);

    //if quantity is greater than the rooms count in the hotel_search localStorage,
    //Show warning and return
    const hotelSearch = JSON.parse(localStorage.getItem('hotel_search')); 
    //If cart is empty, show warning and redirect to hotel booking page 
    if(!hotelSearch) {
      toastr.warning(
        Drupal.t('Please perform a hotel search first.')
      );
      //redirect to hotel booking page
      setTimeout(() => {
      window.location.href = Drupal.url('hotel-booking');
      }, 1500);
      return;
    }
    if (item.qty > hotelSearch.rooms) {
      toastr.warning(
        Drupal.t('You can not select more than @count room(s) as per your search.', {
          '@count': hotelSearch.rooms
        })
      );
      return;
    }

    if (item.qty === 0) {
      delete roomCart.items[rateCode];
    } else {
      roomCart.items[rateCode] = item;
      roomCart.room_id = roomId;
    }

    $row.find('.qty').text(item.qty || 0);

    recalc();
    updateRoomUIState();
    clearRoomSelectionIfEmpty();
  }

  /* ======================================================
     RECALCULATE TOTALS
  ====================================================== */

  function recalc() {
    let subtotal = 0;

    Object.values(roomCart.items).forEach(item => {
      subtotal += item.qty * item.price * roomCart.nights;
    });

    roomCart.subtotal = subtotal;
    roomCart.vat = +(subtotal * 0.05).toFixed(2);
    roomCart.grand_total = +(subtotal + roomCart.vat).toFixed(2);

    localStorage.setItem('roomCart', JSON.stringify(roomCart));
    $('#booking-total-amount').text(roomCart.subtotal.toFixed(2));
  }

  /* ======================================================
     ROOM SELECTION
  ====================================================== */

  function selectRoom($roomCard) {
    $roomCard.addClass('is-selected');
    updateRoomUIState();
  }

  /* ======================================================
     PROCEED BUTTONS
  ====================================================== */

  $('#proceed-btn-rooms').on('click', function () {
    const $btn = $(this);

    if(!roomCart.items || Object.keys(roomCart.items).length === 0) {
        toastr.warning(
          Drupal.t('Please select a room to proceed.')
        );
        return;
    }

    $btn
      .addClass('loading')
      .prop('disabled', true)
      .html('<span class="btn-loader"></span> Processing...');
      
    fetch(Drupal.url('booking/save-cart'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(roomCart)
    })
      .then(() => {
        window.location.href = Drupal.url('hotel-booking-summary');
      })
      .catch(() => {
        $btn
          .removeClass('loading')
          .prop('disabled', false)
          .html('Proceed to Summary');
        alert('Failed to save cart. Please try again.');
      });
  });

})(jQuery, Drupal, once, drupalSettings);
