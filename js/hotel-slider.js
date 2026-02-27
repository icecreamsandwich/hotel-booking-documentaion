(function ($, Drupal, once) {

  function initSlider($slider, options) {
    if ($slider.hasClass('slick-initialized')) {
      return;
    }
    $slider.slick(options);
  }

  Drupal.behaviors.hotelAndRoomSliders = {
    attach(context) {
      //Hotel Slider
      once('hotelSlider', '.hotel-slider', context).forEach(function (el) {
        initSlider($(el), {
          slidesToShow: 3,
          slidesToScroll: 1,
          arrows: true,
          dots: false,
          infinite: false,
          adaptiveHeight: true,
          prevArrow:
            '<button type="button" class="slick-prev slick-arrow">‹</button>',
          nextArrow:
            '<button type="button" class="slick-next slick-arrow">›</button>',
          responsive: [
            {
              breakpoint: 1200,
              settings: { 
                arrows: false,
                dots: true
              }
            },
            {
              breakpoint: 1060,
              settings: {
                slidesToShow: 2,
                arrows: false,
                dots: true
              }
            },
            {
              breakpoint: 768,
              settings: {
                slidesToShow: 1,
                arrows: false,
                dots: true
              }
            }
          ]
        });
      });
      //Room Slider
      once('roomSlider', '.room-slider', context).forEach(function (el) {
        initSlider($(el), {
          slidesToShow: 4,
          slidesToScroll: 1,
          arrows: true,
          dots: false,
          infinite: false,
          adaptiveHeight: true,
          prevArrow:
            '<button type="button" class="slick-prev slick-arrow">‹</button>',
          nextArrow:
            '<button type="button" class="slick-next slick-arrow">›</button>',
          responsive: [
            {
              breakpoint: 1200,
              settings: {
                slidesToShow: 3,
                arrows: false,
                dots: true
              }
            },
            {
              breakpoint: 1060,
              settings: {
                slidesToShow: 2,
                arrows: false,
                dots: true
              }
            },
            {
              breakpoint: 768,
              settings: {
                slidesToShow: 1,
                arrows: false,
                dots: true
              }
            }
          ]
        });
      });

    }
  };

})(jQuery, Drupal, once);
