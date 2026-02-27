(function ($, Drupal, once) {

  Drupal.behaviors.bookingProgress = {
    attach(context) {

      once('bookingProgress', '#proceed-btn', context).forEach(function (btn) {
        $(btn).on('click', function () {

          const total = window.roomCart?.total || 0;
          const roomId = window.roomCart?.room_id || 0;

          console.log("roomCart:", window.roomCart);

          const url = new URL(
            Drupal.url('hotel-booking-summary'),
            window.location.origin
          );
          url.searchParams.set('roomId', roomId);

          window.location.href = url.toString();
        });
      });
    }
  };

})(jQuery, Drupal, once);
