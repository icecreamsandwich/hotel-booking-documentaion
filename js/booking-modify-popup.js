(function (Drupal, once) {
  Drupal.behaviors.bookingModifyPopup = {
    attach(context) {
      once('booking-modify', '.booking-details-pill', context).forEach((pill) => {
        const overlay = document.querySelector('.booking-modify-overlay');
        const popup = document.querySelector('.booking-modify-popup');

        if (!overlay || !popup) {
          console.warn('Booking modify popup markup missing');
          return;
        }

        const closeBtn = popup.querySelector('.popup-close');
        const applyBtn = popup.querySelector('.popup-apply');

        const STORAGE_KEY = 'hotel_search';
        const state = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');

        const dateInput = popup.querySelector('#popup_date_range');

        const picker = window.initHotelDatePicker(dateInput, state);

        // Prefill dates
        if (state.checkin && state.checkout) {
          picker.setDate([state.checkin, state.checkout], true);
        }

        function openPopup() {
          overlay.hidden = false;
          popup.hidden = false;
        }

        function closePopup() {
          overlay.hidden = true;
          popup.hidden = true;
        }

        // CLICK ON THE PILL ITSELF
        pill.addEventListener('click', function (e) {
          e.preventDefault();
          if (!document.body.classList.contains('path-list-rooms')) {
            toastr.warning('Booking details can only be modified on the room listing page');
            return;
          }
          openPopup();
        });

        // Optional keyboard support
        pill.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            if (!document.body.classList.contains('path-list-rooms')) {
              toastr.warning('Booking details can only be modified on the room listing page');
              return;
            }
            openPopup();
          }
        });

        closeBtn.addEventListener('click', closePopup);
        overlay.addEventListener('click', closePopup);

        applyBtn.addEventListener('click', () => {
          updateTempstoreFromPopup()
            .then((response) => {
              // updatePill();
              closePopup();
              toastr.success('Booking details updated successfully');
              const params = new URLSearchParams(window.location.search);
              const hotelId = params.get('hotelId');
              // call ajax request to list-rooms page to get the new content
              setTimeout(() => {    
                window.location.href = `/list-rooms?hotelId=${hotelId}`;
              }, 1000);
            })
            .catch(() => {
              toastr.error('Failed to update booking details');
            });
        });
      });
    }
  };


  // Helper function to update the pill text based on localStorage data
  function updatePill() {
    const data = JSON.parse(localStorage.getItem('hotel_search') || '{}');

    document.querySelector('.booking-details-pill .nights').textContent =
      data.nights || 0;

    document.querySelector('.booking-details-pill .guests').textContent =
      (data.adults || 0) + (data.childs || 0) + (data.infants || 0);

    document.querySelector('.booking-details-pill .rooms').textContent =
      data.rooms || 1;
  }

  // Function to send updated booking details to the server and update tempstore
  function updateTempstoreFromPopup() {
    const data = JSON.parse(localStorage.getItem('hotel_search') || '{}');
    return fetch('/ajax/booking/update-tempstore', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify(data)
    }).then(res => res.text())
      .then(text => {
        try {
          return JSON.parse(text);
        } catch (e) {
          console.error('Invalid JSON response:', text);
          throw e;
        }
      });
  }

})(Drupal, once);
