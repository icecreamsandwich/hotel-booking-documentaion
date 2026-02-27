(function ($, Drupal, drupalSettings, once) {

  Drupal.behaviors.accessGuard = {
    attach(context) {

      once('access-guard', 'body', context).forEach(() => {

        function isEmptyObject(obj) {
          return !obj || Object.keys(obj).length === 0;
        }

        function redirectToListing(message) {
          if (!window.__accessGuardRedirected) {
            window.__accessGuardRedirected = true;

            if (message) {
              toastr.warning(Drupal.t(message));
            }

            setTimeout(() => {
              window.location.href = Drupal.url('hotel-booking');
            }, 1500);
          }
        }

        // Safe parse
        function safeParse(key) {
          try {
            return JSON.parse(localStorage.getItem(key) || 'null');
          } catch (e) {
            localStorage.removeItem(key);
            return null;
          }
        }

        const roomCart = safeParse('roomCart');
        const guestCheckout = safeParse('guestCheckout');

        // Normalize path (remove lang prefix)
        const lang = drupalSettings.path.currentLanguage?.id || 'en';
        let path = window.location.pathname;
        path = path.replace(new RegExp('^/' + lang + '(?=/|$)'), '');
        if (!path.startsWith('/')) path = '/' + path;

        // Detect refresh
        const navEntries = performance.getEntriesByType("navigation");
        const navType = navEntries.length ? navEntries[0].type : null;
        const isReload = navType === 'reload';

        const confirmationPath = '/booking/confirmation';

        // ONLY guard confirmation page on refresh
        if ((path === confirmationPath || path.startsWith(confirmationPath + '/')) && isReload) {
          redirectToListing('This confirmation page cannot be refreshed. Please start a new booking.');
          return;
        }

        // Normal guard for other pages
        const requiresRoomCart = [
          '/booking/guest-checkout',
          '/booking/payment',
        ];

        const requiresGuestData = [
          '/booking/payment',
        ];

        if (
          requiresRoomCart.some(p => path === p || path.startsWith(p + '/')) &&
          (isEmptyObject(roomCart) || isEmptyObject(roomCart.items))
        ) {
          redirectToListing('Your booking session has expired. Please select a room again.');
          return;
        }

        if (
          requiresGuestData.some(p => path === p || path.startsWith(p + '/')) &&
          isEmptyObject(guestCheckout)
        ) {
          redirectToListing('Please enter guest details to continue.');
          return;
        }

      });
    }
  };

})(jQuery, Drupal, drupalSettings, once);
