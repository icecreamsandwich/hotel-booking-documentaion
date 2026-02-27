(function ($, Drupal, once) {

  //After user modify the search criteria in room listing page, this script will update the hotel_search localStorage and trigger the booking summary block refresh to reflect the updated search criteria.
  window.initHotelDatePicker = function (input, state, onUpdate) {
      return flatpickr(input, {
        mode: 'range',
        minDate: 'today',
        dateFormat: 'Y-m-d',

        onClose(selectedDates) {
          if (selectedDates.length === 2) {
            const nights =
              (selectedDates[1] - selectedDates[0]) / (1000 * 60 * 60 * 24);

            state.checkin = flatpickr.formatDate(selectedDates[0], 'Y-m-d');
            state.checkout = flatpickr.formatDate(selectedDates[1], 'Y-m-d');
            state.nights = Math.round(nights);

            localStorage.setItem('hotel_search', JSON.stringify(state));
            onUpdate && onUpdate(state);
          }
        }
      });
    };

   // This behaviour will manage the date picker and combine the 
   // guest selection localStorage and update  the hotel_search localStorage accordingly.

  Drupal.behaviors.hotelSearch = {
    attach(context) {

      const form = once('hotel-search', '#hotel-search-form', context);
      if (!form.length) return;

      const dateInput = document.getElementById('date_range');
      if (!dateInput) return;

      const STORAGE_KEY = 'hotel_search';

      const defaults = {
        checkin: '',
        checkout: '',
        adults: 0,
        childs: 0,
        infants: 0,
        rooms: 0,
        nights: 0
      };

      let state = Object.assign(
        {},
        defaults,
        JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}')
      );

      /* ----------------------------
       * Flatpickr
       * ---------------------------- */
      const picker = flatpickr(dateInput, {
        mode: 'range',
        minDate: 'today',
        dateFormat: 'Y-m-d',
        clickOpens: true,

        onChange(selectedDates) {
          picker.set('minDate', 'today');

          if (selectedDates.length === 1) {
            picker.set('minDate', selectedDates[0]);
          }

          // When user starts selecting a new range, restore minDate
          if (selectedDates.length === 0) {
            picker.set('minDate', 'today');
          }
        },

        onClose(selectedDates) {
          if (selectedDates.length === 2) {
            const checkin = picker.formatDate(selectedDates[0], 'Y-m-d');
            const checkout = picker.formatDate(selectedDates[1], 'Y-m-d');

            const nights = Math.round(
              (selectedDates[1] - selectedDates[0]) / (1000 * 60 * 60 * 24)
            );

            state.checkin = checkin;
            state.checkout = checkout;
            state.nights = nights;

            localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
          }
        }
      });

      //Open date picker on click of date box
      once('date-box-open', '.hotel-search-item.date-picker', context).forEach((el) => {
        el.addEventListener('click', (e) => {
          e.preventDefault();
          picker.open();
        });
      });


      /* ----------------------------
       * Prefill from localStorage
       * ---------------------------- */
      if (state.checkin && state.checkout) {
        picker.setDate([state.checkin, state.checkout], true);
        checkin = state.checkin;
        checkout = state.checkout;
      }

      /* ----------------------------
       * Form Submit
       * ---------------------------- */
      form[0].addEventListener('submit', function (e) {
        e.preventDefault();
        const checkin = state.checkin;;
        const checkout = state.checkout;
        if (!checkin || !checkout) {
          toastr.warning('Please select check-in and check-out dates');
          return;
        }

        // Always re-read guest data (latest state)
        const data = JSON.parse(localStorage.getItem(STORAGE_KEY));
        if (!data || !data.adults || data.adults <= 0) {
          toastr.warning('Please select guests');
          return;
        }
        if (!data || !data.rooms || data.rooms <= 0) {
          toastr.warning('Please select the rooms');
          return;
        }
        const guests = data.adults + data.childs + data.infants;
        data.guests = guests;
      
        const url = new URL('/list-hotels', window.location.origin);

        url.searchParams.set('checkin', checkin);
        url.searchParams.set('checkout', checkout);
        url.searchParams.set('guests', data.guests);
        url.searchParams.set('adults', data.adults);
        url.searchParams.set('childs', data.childs);
        url.searchParams.set('infants', data.infants);
        url.searchParams.set('rooms', data.rooms);
        // url.searchParams.set('nights', data.nights);

        window.location.href = url.toString();
      });
    }
  };

  // For terms and conditions popup on click of tandc link in room listing.
  Drupal.behaviors.roomTerms = {
    attach: function (context) {
      once('room-terms', '#tandc', context).forEach(function (element) {
        $(element).on('click', function (e) {
          e.preventDefault();
          var roomId = $(this).data('room-id');
          console.log('Fetching terms for room ID:', roomId);
          $.ajax({
            url: '/room/terms/' + roomId,
            type: 'GET',
            dataType: 'json',
            success: function (response) {
              if (response.status === 'success') {
                showTermsPopup(response.content);
              } else {
                toastr.warning(response.message);
              }
            }
          });
        });
      });

      function showTermsPopup(content) {
        var popupHtml = `
          <div class="terms-overlay">
            <div class="terms-popup">
              <button class="close-popup">×</button>
              <div class="terms-content">${content}</div>
            </div>
          </div>
        `;

        $('body').append(popupHtml);
      }

      // Close popup (delegated — works for dynamic HTML)
      $(once('terms-close', 'body', context)).on(
        'click',
        '.close-popup, .terms-overlay',
        function (e) {
          console.log('Closing terms popup');
          console.log('Clicked element:', e.target);
          if ($(e.target).is('.terms-overlay, .close-popup')) {
            $('.terms-overlay').remove();
          }
        }
      );
    }
  };


  //Conditionally display the hotel booking logo in the header based on the current path. 
  // It will show the logo on hotel booking related pages and hide it on other pages.
  Drupal.behaviors.hotelBookingLogo = {
    attach: function (context) {
      once('hotel-booking-logo', '.hotel-booking-logo', context).forEach(function (element) {
        var path = window.location.pathname
          .replace(/^\/(en|ar)\//, '/') // optional: language prefix handling
          .replace(/^\/+|\/+$/g, '');

        var allowedPaths = [
          'hotel-booking',
          'list-hotels',
          'list-rooms',
          'hotel-booking-summary'
        ];
        var isBookingSubPath = path.startsWith('booking/');
      
        if (allowedPaths.includes(path) || isBookingSubPath) {
          element.style.display = 'block';
        }
      });
    }
  };

})(jQuery, Drupal, once);
