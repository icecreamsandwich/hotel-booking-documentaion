(function ($, Drupal, once) {

  // This behaviour will manage the guest picker functionality and updating 
  // the hotel_search localStorage accordingly.
  Drupal.behaviors.hotelGuestPicker = {
    attach: function (context) {
      once('hotelGuestPicker', '#guestPicker, [data-guest-picker]', context).forEach(function (wrapper) {
        const $wrapper = $(wrapper);
        const STORAGE_KEY = 'hotel_search';
        const defaults = {
          adults: 0,
          childs: 0,
          infants: 0,
          rooms: 0,
          nights: 0
        };

        let state = $.extend({}, defaults, JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}'));
        
        function saveState() {
          if (!state.checkin || !state.checkout) {
            console.warn('Guest update without dates – preserving existing dates');
          }
          const latest = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
          // Merge WITHOUT losing dates
          state = $.extend({}, latest, state);
          state.checkin = latest.checkin || '';
          state.checkout = latest.checkout || ''; 
          localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
          updateUI();
        }

        function updateUI() {
          $wrapper.find('.count').each(function () {
            const type = $(this).data('type');
            $(this).text(state[type]);
          });

          const totalGuests = state.adults + state.childs + state.infants;

          $wrapper.find('.guest-summary-text').text(
            totalGuests + ' Guest' + (totalGuests > 1 ? 's' : '') +
            ' in ' + state.rooms + ' Room' + (state.rooms > 1 ? 's' : '')
          );
        }

        $wrapper.find('.plus, .minus').on('click', function (e) {
          e.preventDefault();

          const type = $(this).data('type');
          const isPlus = $(this).hasClass('plus');

          if (isPlus) {
            state[type]++;
          } else {
            const min = (type === 'adults' || type === 'rooms') ? 1 : 0;
            state[type] = Math.max(min, state[type] - 1);
          }

          saveState();
        });

        $wrapper.find('.guest-summary').on('click', function (e) {
          e.stopPropagation();
          $wrapper.find('.guest-dropdown').toggle();
        });

        $(document).on('click', function () {
          $wrapper.find('.guest-dropdown').hide();
        });

        $wrapper.find('.guest-dropdown').on('click', function (e) {
          e.stopPropagation();
        });

        updateUI();
      });
    }
  };

})(jQuery, Drupal, once);
