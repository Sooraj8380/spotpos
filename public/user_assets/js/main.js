/*
Theme Name: Lassippers - Juice Bar & Shop HTML5 Template.
Author: Metropolitanthemes
Author URL: https://themeforest.net/user/metropolitantheme
Version: 1.0.0

%%%%%%% JS INDEX %%%%%%%

01. Preloader
02. Anchor Scroll
03. Sticky Header
04. Offcanvas Menu
05. Custom Cursor
06. Magnetic Buttons
07. Hero Reveal
08. Scroll Reveals
09. Image Parallax
10. Marquee
11. Counters
12. Offer Countdown
13. Testimonial Slider
14. Back To Top
15. Video Modal
16. Quantity Stepper
17. Product Gallery
18. Header Search
19. Product Carousel
20. Contact Form
21. Shop Sorting
*/
(function ($) {
  'use strict';

  // JS is running - swap the no-js fallback class
  document.documentElement.classList.replace('no-js', 'js');

  gsap.registerPlugin(ScrollTrigger);

  var scrollTriggerRefreshTimeout;
  function scheduleScrollTriggerRefresh() {
    window.clearTimeout(scrollTriggerRefreshTimeout);
    scrollTriggerRefreshTimeout = window.setTimeout(function () {
      ScrollTrigger.refresh();
    }, 100);
  }

  document.addEventListener('load', function (event) {
    if (event.target && event.target.tagName === 'IMG') {
      scheduleScrollTriggerRefresh();
    }
  }, true);
  window.addEventListener('pageshow', scheduleScrollTriggerRefresh);

  // Respect the user's reduced-motion preference: content renders instantly.
  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var stopSmoothWheelScroll = function () {};

  /*-------------------------------------------------------------------------------
  01. Preloader
  -------------------------------------------------------------------------------*/
  function doPreloader() {
    var $preloader = $('.lc-preloader');
    if (reducedMotion) {
      $preloader.hide();
      doCounters();
      return;
    }
    if (!$preloader.length) {
      doHeroReveal();
      return;
    }
    // rAF is throttled in hidden tabs -- skip the intro so the page never sticks on the preloader
    if (document.hidden) {
      $preloader.hide();
      doHeroReveal();
      return;
    }
    var tl = gsap.timeline();
    tl.to('.lc-preloader .preloader-mark, .lc-preloader-brand span', {
      yPercent: -120,
      opacity: 0,
      duration: 0.6,
      stagger: 0.05,
      ease: 'power3.in',
      delay: 0.55
    });
    tl.to('.lc-preloader-bars .bar', {
      scaleY: 0,
      transformOrigin: 'top center',
      duration: 0.8,
      stagger: 0.08,
      ease: 'power4.inOut'
    }, '-=0.15');
    tl.set($preloader, { display: 'none' });
    tl.add(function () {
      doHeroReveal();
    }, '-=0.55');
  }

  /*-------------------------------------------------------------------------------
  02. Anchor Scroll
  -------------------------------------------------------------------------------*/
  function doAnchorScroll() {
    function scrollToAnchor(href) {
      var $target = $(href);
      stopSmoothWheelScroll();
      window.scrollTo({
        top: Math.max(0, $target.offset().top - 90),
        behavior: reducedMotion ? 'auto' : 'smooth'
      });
    }

    $('a[href^="#"]').on('click', function (e) {
      var href = $(this).attr('href');
      if (href.length > 1 && $(href).length) {
        e.preventDefault();
        if (window.location.hash !== href) {
          window.history.pushState(null, '', href);
        }
        scrollToAnchor(href);
      }
    });
    $(window).on('popstate', function () {
      var href = window.location.hash;
      if (href && $(href).length) {
        scrollToAnchor(href);
      } else {
        stopSmoothWheelScroll();
        window.scrollTo({
          top: 0,
          behavior: reducedMotion ? 'auto' : 'smooth'
        });
      }
    });
  }

  function doSmoothWheelScroll() {
    var motionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var frame = 0;
    var currentY = window.scrollY;
    var targetY = currentY;
    var previousFrameTime = 0;
    var originalScrollBehavior = '';

    function stop() {
      if (!frame) { return; }
      window.cancelAnimationFrame(frame);
      frame = 0;
      document.documentElement.style.scrollBehavior = originalScrollBehavior;
      currentY = window.scrollY;
      targetY = currentY;
    }

    function hasScrollableParent(element, deltaY) {
      while (element && element !== document.body && element !== document.documentElement) {
        var overflowY = window.getComputedStyle(element).overflowY;
        if (/(auto|scroll|overlay)/.test(overflowY) && element.scrollHeight > element.clientHeight) {
          var canScroll = deltaY > 0
            ? element.scrollTop + element.clientHeight < element.scrollHeight
            : element.scrollTop > 0;
          if (canScroll) { return true; }
        }
        element = element.parentElement;
      }
      return false;
    }

    function animate(timestamp) {
      if (motionQuery && motionQuery.matches) {
        stop();
        return;
      }
      var elapsed = Math.min(timestamp - previousFrameTime, 50);
      previousFrameTime = timestamp;
      currentY += (targetY - currentY) * (1 - Math.exp(-elapsed / 110));
      window.scrollTo(0, currentY);
      if (Math.abs(targetY - currentY) < 0.5) {
        currentY = targetY;
        window.scrollTo(0, currentY);
        frame = 0;
        document.documentElement.style.scrollBehavior = originalScrollBehavior;
        currentY = window.scrollY;
        targetY = currentY;
        return;
      }
      frame = window.requestAnimationFrame(animate);
    }

    stopSmoothWheelScroll = stop;
    window.addEventListener('wheel', function (event) {
      if (event.defaultPrevented || !event.cancelable || event.ctrlKey || event.metaKey ||
          event.shiftKey || event.deltaX !== 0 || event.deltaY === 0 ||
          (motionQuery && motionQuery.matches) ||
          document.body.classList.contains('lc-menu-open') ||
          document.body.classList.contains('modal-open') ||
          document.querySelector('.modal.show')) {
        stop();
        return;
      }

      var target = event.target.nodeType === 1 ? event.target : event.target.parentElement;
      if (!target || target.closest('input, textarea, select, [contenteditable="true"], [role="textbox"]') ||
          hasScrollableParent(target, event.deltaY)) {
        stop();
        return;
      }

      var deltaY = event.deltaY;
      if (event.deltaMode === 1) {
        deltaY *= 16;
      } else if (event.deltaMode === 2) {
        deltaY *= window.innerHeight;
      }

      if (!frame) {
        currentY = window.scrollY;
        targetY = currentY;
        originalScrollBehavior = document.documentElement.style.scrollBehavior;
        document.documentElement.style.scrollBehavior = 'auto';
        previousFrameTime = performance.now();
      }
      targetY = Math.max(0, Math.min(
        document.documentElement.scrollHeight - window.innerHeight,
        targetY + deltaY
      ));
      event.preventDefault();
      if (!frame) {
        frame = window.requestAnimationFrame(animate);
      }
    }, { passive: false });

    window.addEventListener('pointerdown', stop, { passive: true });
    window.addEventListener('touchstart', stop, { passive: true });
    window.addEventListener('keydown', function (event) {
      if (['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End', ' '].indexOf(event.key) !== -1) {
        stop();
      }
    }, true);
  }

  /*-------------------------------------------------------------------------------
  03. Sticky Header
  -------------------------------------------------------------------------------*/
  function doSticky() {
    var $header = $('.header-area');
    if (!$header.length) { return; }
    var lastScroll = 0;
    $(window).on('scroll lc:scroll', function () {
      var current = $(window).scrollTop();
      if (current > 120) {
        $header.addClass('sticky-active');
      } else {
        $header.removeClass('sticky-active');
      }
      if (current > lastScroll && current > 500) {
        $header.addClass('header-hidden');
      } else {
        $header.removeClass('header-hidden');
      }
      lastScroll = current;
    });
  }

  /*-------------------------------------------------------------------------------
  04. Offcanvas Menu
  -------------------------------------------------------------------------------*/
  function doOffcanvas() {
    var $menu = $('.lc-offcanvas');
    var $overlay = $('.lc-offcanvas-overlay');
    var $toggle = $('.lc-menu-toggle');
    var $close = $('.lc-offcanvas-close');

    function setMenuOpen(isOpen, restoreFocus) {
      $menu.toggleClass('open', isOpen)
        .attr('aria-hidden', isOpen ? 'false' : 'true');
      $overlay.toggleClass('open', isOpen);
      $toggle.attr('aria-expanded', isOpen ? 'true' : 'false');
      $('body').toggleClass('lc-menu-open', isOpen);
      if (isOpen) {
        $menu.removeAttr('inert');
      } else {
        $menu.attr('inert', '');
      }
      if (restoreFocus) {
        $toggle.trigger('focus');
      }
    }

    $('.lc-menu-toggle').on('click', function (e) {
      e.preventDefault();
      setMenuOpen(true, false);
      $close.trigger('focus');
    });
    $close.add($overlay).on('click', function (e) {
      e.preventDefault();
      setMenuOpen(false, true);
    });
    $('.lc-offcanvas a[href^="#"]').on('click', function () {
      setMenuOpen(false, false);
    });
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape' && $menu.hasClass('open')) {
        e.preventDefault();
        setMenuOpen(false, true);
      }
    });
    $(window).on('resize', function () {
      if (window.innerWidth > 991 && $menu.hasClass('open')) {
        setMenuOpen(false, false);
      }
    });
  }

  /*-------------------------------------------------------------------------------
  05. Custom Cursor
  -------------------------------------------------------------------------------*/
  function doCursor() {
    var cursor = document.querySelector('.lc-cursor');
    if (!cursor) { return; }
    var cx = gsap.quickTo(cursor, 'x', { duration: 0.18, ease: 'power2.out' });
    var cy = gsap.quickTo(cursor, 'y', { duration: 0.18, ease: 'power2.out' });
    gsap.set(cursor, { opacity: 0 });
    var shown = false;
    $(window).on('mousemove', function (e) {
      if (!shown) {
        shown = true;
        gsap.to(cursor, { opacity: 1, duration: 0.3 });
      }
      cx(e.clientX - 12);
      cy(e.clientY - 12);
    });
    $('a, button, .lc-btn, .swiper-slide').on('mouseenter', function () {
      gsap.to(cursor, { scale: 1.7, duration: 0.3 });
    }).on('mouseleave', function () {
      gsap.to(cursor, { scale: 1, duration: 0.3 });
    });
  }

  /*-------------------------------------------------------------------------------
  06. Magnetic Buttons
  -------------------------------------------------------------------------------*/
  function doMagnetic() {
    $('.lc-magnetic').each(function () {
      var el = this;
      var xTo = gsap.quickTo(el, 'x', { duration: 0.5, ease: 'elastic.out(1, 0.4)' });
      var yTo = gsap.quickTo(el, 'y', { duration: 0.5, ease: 'elastic.out(1, 0.4)' });
      $(el).on('mousemove', function (e) {
        var rect = el.getBoundingClientRect();
        xTo((e.clientX - rect.left - rect.width / 2) * 0.35);
        yTo((e.clientY - rect.top - rect.height / 2) * 0.35);
      }).on('mouseleave', function () {
        xTo(0);
        yTo(0);
      });
    });
  }

  /*-------------------------------------------------------------------------------
  07. Hero Reveal
  -------------------------------------------------------------------------------*/
  var heroSwiper = null;

  function animateHeroSlide($slide, delay) {
    var tl = gsap.timeline({ defaults: { ease: 'power4.out' }, delay: delay || 0 });
    tl.fromTo($slide.find('.hero-title .line-inner'), { yPercent: 115 }, {
      yPercent: 0,
      duration: 1.1,
      stagger: 0.14
    });
    tl.fromTo($slide.find('.hero-badge, .hero-text, .hero-btns, .hero-social'), { y: 34, opacity: 0 }, {
      y: 0,
      opacity: 1,
      duration: 0.9,
      stagger: 0.12
    }, '-=0.7');
    tl.fromTo($slide.find('.hero-slide-bg img'), { scale: 1.16 }, {
      scale: 1.08,
      duration: 1.6,
      ease: 'power2.out'
    }, 0);
  }

  function doHeroSlider() {
    // Home 01: crossfading hero slides - image + video backgrounds with per-slide content
    if (typeof Swiper !== 'undefined' && $('.hero-bg-slider').length) {
      new Swiper('.hero-bg-slider', {
        effect: 'fade',
        fadeEffect: { crossFade: true },
        rewind: true,
        speed: 1600,
        grabCursor: true,
        autoplay: { delay: 9000, disableOnInteraction: false },
        navigation: {
          nextEl: '.hero-two .bg-next',
          prevEl: '.hero-two .bg-prev'
        }
      });
    }
    if (typeof Swiper === 'undefined' || !$('.hero-slider').length) { return; }
    // Interleave parallax: backgrounds travel at 0.4x of the swipe distance
    var interleaveOffset = 0.4;
    heroSwiper = new Swiper('.hero-slider', {
      speed: 1200,
      rewind: true,
      grabCursor: true,
      watchSlidesProgress: true,
      resistance: true,
      resistanceRatio: 0.5,
      autoplay: {
        delay: 6500,
        disableOnInteraction: false
      },
      pagination: {
        el: '.hero-pagination',
        clickable: true
      },
      navigation: {
        nextEl: '.hero-next',
        prevEl: '.hero-prev'
      },
      on: {
        progress: function () {
          var swiper = this;
          for (var i = 0; i < swiper.slides.length; i++) {
            var slideProgress = swiper.slides[i].progress;
            var innerOffset = swiper.width * interleaveOffset;
            var innerTranslate = slideProgress * innerOffset;
            var bg = swiper.slides[i].querySelector('.hero-slide-bg');
            if (bg) { bg.style.transform = 'translate3d(' + innerTranslate + 'px, 0, 0)'; }
          }
        },
        touchStart: function () {
          var swiper = this;
          for (var i = 0; i < swiper.slides.length; i++) {
            swiper.slides[i].style.transition = '';
          }
        },
        setTransition: function (speed) {
          var swiper = this;
          for (var i = 0; i < swiper.slides.length; i++) {
            var bg = swiper.slides[i].querySelector('.hero-slide-bg');
            swiper.slides[i].style.transition = speed + 'ms';
            if (bg) { bg.style.transition = speed + 'ms'; }
          }
        },
        slideChangeTransitionStart: function () {
          animateHeroSlide($(this.slides[this.activeIndex]), 0.15);
        }
      }
    });
    heroSwiper.autoplay.stop();
  }

  function doHeroReveal() {
    if (reducedMotion) { return; }
    if (heroSwiper) {
      animateHeroSlide($(heroSwiper.slides[heroSwiper.activeIndex]), 0);
      heroSwiper.autoplay.start();
    } else if ($('.hero-two').length) {
      var tl = gsap.timeline({ defaults: { ease: 'power4.out' } });
      tl.fromTo('.hero-two .hero-title .line-inner', { yPercent: 115 }, {
        yPercent: 0,
        duration: 1.1,
        stagger: 0.14
      });
      tl.fromTo('.hero-two .hero-badge, .hero-two .hero-text, .hero-two .hero-btns', { y: 34, opacity: 0 }, {
        y: 0,
        opacity: 1,
        duration: 0.9,
        stagger: 0.12
      }, '-=0.7');
      if ($('.hero-two .hero-card').length) {
        tl.fromTo('.hero-two .hero-card', { scale: 0.8, opacity: 0 }, {
          scale: 1,
          opacity: 1,
          duration: 0.7,
          ease: 'back.out(1.6)'
        }, '-=0.4');
      }
    }
    if ($('.hero-stats .stat-item').length) {
      gsap.fromTo('.hero-stats .stat-item', { y: 30, opacity: 0 }, {
        y: 0,
        opacity: 1,
        duration: 0.8,
        stagger: 0.1,
        delay: 0.6,
        ease: 'power4.out'
      });
    }
    if ($('.hero-two .stat-chip').length) {
      gsap.fromTo('.hero-two .stat-chip', { y: 34, opacity: 0 }, {
        y: 0,
        opacity: 1,
        duration: 0.9,
        stagger: 0.1,
        delay: 0.9,
        ease: 'power4.out'
      });
    }
    doCounters();
  }

  /*-------------------------------------------------------------------------------
  08. Scroll Reveals
  -------------------------------------------------------------------------------*/
  function doScrollReveals() {
    if (reducedMotion) {
      // No animations: show the reveal elements immediately
      gsap.set('.fade-top, .fade-in', { opacity: 1 });
      return;
    }
    $('.fade-wrapper').each(function () {
      var items = $(this).find('.fade-top');
      if (!items.length) { return; }
      gsap.fromTo(items, { y: 60, opacity: 0 }, {
        y: 0,
        opacity: 1,
        duration: 1,
        stagger: 0.12,
        ease: 'power3.out',
        scrollTrigger: {
          trigger: this,
          start: 'top 82%'
        }
      });
    });
    $('.fade-in').each(function () {
      gsap.fromTo(this, { opacity: 0, y: 30 }, {
        opacity: 1,
        y: 0,
        duration: 1,
        ease: 'power3.out',
        scrollTrigger: {
          trigger: this,
          start: 'top 85%'
        }
      });
    });
    $('.section-title').each(function () {
      gsap.from($(this).children(), {
        y: 44,
        opacity: 0,
        duration: 1,
        stagger: 0.12,
        ease: 'power3.out',
        scrollTrigger: {
          trigger: this,
          start: 'top 86%'
        }
      });
    });
  }

  /*-------------------------------------------------------------------------------
  09. Image Parallax
  -------------------------------------------------------------------------------*/
  function doParallax() {
    if (reducedMotion) { return; }
    $('.lc-parallax-img img').each(function () {
      // Full-bleed video banners travel further than inline images
      var $wrap = $(this).closest('.lc-parallax-img');
      var strong = $wrap.hasClass('video-banner') || $wrap.hasClass('video-fullbleed');
      var travel = strong ? 13 : 8;
      // Bleed past the wrapper so the travel never exposes a gap
      gsap.set(this, { scale: strong ? 1.32 : 1.18, transformOrigin: 'center center' });
      gsap.fromTo(this, { yPercent: -travel }, {
        yPercent: travel,
        ease: 'none',
        scrollTrigger: {
          trigger: $wrap[0],
          start: 'top bottom',
          end: 'bottom top',
          scrub: true
        }
      });
    });
  }

  function doShapeDrift() {
    if (reducedMotion) { return; }
    $('.lc-shape.style-drift').each(function (i) {
      var dir = i % 2 ? 26 : -26;
      gsap.fromTo(this, { y: -dir }, {
        y: dir,
        ease: 'none',
        scrollTrigger: {
          trigger: this.parentNode,
          start: 'top bottom',
          end: 'bottom top',
          scrub: true
        }
      });
    });
  }

  /*-------------------------------------------------------------------------------
  10. Marquee
  -------------------------------------------------------------------------------*/
  function doMarquee() {
    if (reducedMotion) { return; }
    $('.marquee-track').each(function () {
      var track = this;
      var item = $(track).find('.marquee-item').first();
      if (!item.length) { return; }
      var distance = item.outerWidth(true);
      gsap.to(track, {
        x: -distance,
        duration: distance / 55,
        ease: 'none',
        repeat: -1,
        modifiers: {
          x: gsap.utils.unitize(function (x) {
            return parseFloat(x) % distance;
          })
        }
      });
    });
  }

  /*-------------------------------------------------------------------------------
  11. Counters
  -------------------------------------------------------------------------------*/
  var countersDone = false;
  function doCounters() {
    if (countersDone) { return; }
    countersDone = true;
    if (reducedMotion) {
      $('.lc-counter').each(function () {
        this.textContent = $(this).data('count');
      });
      return;
    }
    $('.lc-counter').each(function () {
      var el = this;
      var target = parseInt($(el).attr('data-count'), 10);
      var obj = { val: 0 };
      gsap.to(obj, {
        val: target,
        duration: 2,
        ease: 'power2.out',
        onUpdate: function () {
          el.textContent = Math.round(obj.val);
        },
        scrollTrigger: {
          trigger: el,
          start: 'top 92%'
        }
      });
    });
  }

  /*-------------------------------------------------------------------------------
  12. Offer Countdown
  -------------------------------------------------------------------------------*/
  function doCountdown() {
    var $box = $('.offer-countdown');
    if (!$box.length) { return; }
    // Rolling weekly target (next Sunday 23:59) so the demo never expires.
    // Replace with a fixed date for a real campaign: new Date('2026-12-31T23:59:59')
    function nextTarget() {
      var now = new Date();
      var t = new Date(now);
      t.setDate(now.getDate() + ((7 - now.getDay()) % 7));
      t.setHours(23, 59, 59, 0);
      if (t <= now) { t.setDate(t.getDate() + 7); }
      return t;
    }
    var end = nextTarget();
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function tick() {
      var diff = end - new Date();
      if (diff <= 0) { end = nextTarget(); diff = end - new Date(); }
      $('#offer-days').text(pad(Math.floor(diff / 86400000)));
      $('#offer-hours').text(pad(Math.floor(diff / 3600000) % 24));
      $('#offer-mins').text(pad(Math.floor(diff / 60000) % 60));
      $('#offer-secs').text(pad(Math.floor(diff / 1000) % 60));
    }
    tick();
    setInterval(tick, 1000);
  }

  /*-------------------------------------------------------------------------------
  13. Testimonial Slider
  -------------------------------------------------------------------------------*/
  function doTestimonialSlider() {
    if (typeof Swiper === 'undefined' || !$('.testimonial-slider').length) { return; }
    var twoUp = $('.testimonial-slider').attr('data-slides') === '2';
    new Swiper('.testimonial-slider', {
      slidesPerView: 1,
      breakpoints: twoUp ? { 992: { slidesPerView: 2 } } : {},
      spaceBetween: 24,
      speed: 800,
      loop: true,
      autoplay: {
        delay: 5500
      },
      pagination: {
        el: '.testimonial-fraction',
        type: 'fraction'
      },
      navigation: {
        nextEl: '.testimonial-next',
        prevEl: '.testimonial-prev'
      }
    });
  }

  /*-------------------------------------------------------------------------------
  14. Back To Top
  -------------------------------------------------------------------------------*/
  function doBackTop() {
    var $btn = $('.lc-backtop');
    if (!$btn.length) { return; }
    var circle = $btn.find('circle')[0];
    var circumference = 2 * Math.PI * 24;
    circle.style.strokeDasharray = circumference;
    $(window).on('scroll lc:scroll', function () {
      var scrollTop = $(window).scrollTop();
      var docHeight = $(document).height() - $(window).height();
      var progress = docHeight > 0 ? scrollTop / docHeight : 0;
      circle.style.strokeDashoffset = circumference * (1 - progress);
      if (scrollTop > 400) {
        $btn.addClass('active');
      } else {
        $btn.removeClass('active');
      }
    });
    $btn.on('click', function () {
      stopSmoothWheelScroll();
      window.scrollTo({
        top: 0,
        behavior: reducedMotion ? 'auto' : 'smooth'
      });
    });
  }

  /*-------------------------------------------------------------------------------
  15. Video Modal
  -------------------------------------------------------------------------------*/
  function doVideoModal() {
    var $modal = $('#videoModal');
    if (!$modal.length) { return; }
    $modal.on('shown.bs.modal', function () {
      var $frame = $(this).find('iframe');
      $frame.attr('src', $frame.attr('data-src'));
    });
    $modal.on('hidden.bs.modal', function () {
      $(this).find('iframe').attr('src', '');
    });
  }

  /*-------------------------------------------------------------------------------
  16. Quantity Stepper
  -------------------------------------------------------------------------------*/
  function doQuantity() {
    $('.qty-stepper .qty-btn').on('click', function () {
      var $input = $(this).siblings('.qty-input');
      var val = parseInt($input.val(), 10) || 1;
      if ($(this).hasClass('plus')) {
        val += 1;
      } else if (val > 1) {
        val -= 1;
      }
      $input.val(val);
    });
  }

  /*-------------------------------------------------------------------------------
  17. Product Gallery
  -------------------------------------------------------------------------------*/
  function doProductGallery() {
    $('.details-thumbs button').on('click', function () {
      $('.details-gallery img').attr('src', $(this).data('img'));
      $(this).parent().addClass('active').siblings().removeClass('active');
    });
  }

  /*-------------------------------------------------------------------------------
  18. Header Search
  -------------------------------------------------------------------------------*/
  function doHeaderSearch() {
    $('.header-search .search-toggle').on('click', function (e) {
      e.preventDefault();
      $(this).closest('.header-search').toggleClass('open');
    });
  }

  /*-------------------------------------------------------------------------------
  19. Product Carousel
  -------------------------------------------------------------------------------*/
  function doProductCarousel() {
    if (typeof Swiper === 'undefined' || !$('.product-carousel').length) { return; }
    new Swiper('.product-carousel', {
      slidesPerView: 1.15,
      spaceBetween: 24,
      speed: 700,
      loop: true,
      autoplay: {
        delay: 2500,
        disableOnInteraction: false
      },
      navigation: {
        nextEl: '.pc-next',
        prevEl: '.pc-prev'
      },
      breakpoints: {
        576: { slidesPerView: 2 },
        992: { slidesPerView: 3 },
        1200: { slidesPerView: 4 }
      }
    });
  }

  /*-------------------------------------------------------------------------------
  20. Contact Form
  -------------------------------------------------------------------------------*/
  /*-------------------------------------------------------------------------------
  21. Shop Sorting
  -------------------------------------------------------------------------------*/
  function doShopSorting() {
    var $select = $('.shop-area .sort-select');
    if (!$select.length) { return; }
    var $grid = $('.shop-area .shop-grid');
    var original = $grid.children().toArray();
    var priceOf = function (el) {
      return parseFloat($(el).find('.price').first().text().replace(/[^0-9.]/g, '')) || 0;
    };
    var nameOf = function (el) {
      return $(el).find('.title').first().text().trim().toLowerCase();
    };
    $select.on('change', function () {
      var items = original.slice();
      if (this.value === 'price-asc') {
        items.sort(function (a, b) { return priceOf(a) - priceOf(b); });
      } else if (this.value === 'price-desc') {
        items.sort(function (a, b) { return priceOf(b) - priceOf(a); });
      } else if (this.value === 'name') {
        items.sort(function (a, b) { return nameOf(a) < nameOf(b) ? -1 : 1; });
      }
      $grid.append(items);
    });
  }

  /*-------------------------------------------------------------------------------
  Init
  -------------------------------------------------------------------------------*/
  $(document).ready(function () {
    doShopSorting();
    doSmoothWheelScroll();
    doAnchorScroll();
    doHeroSlider();
    doSticky();
    doOffcanvas();
    doCursor();
    doMagnetic();
    doScrollReveals();
    doParallax();
    doShapeDrift();
    doMarquee();
    doCountdown();
    doVideoModal();
    doTestimonialSlider();
    doProductCarousel();
    doQuantity();
    doProductGallery();
    doHeaderSearch();
    doBackTop();
  });

  $(window).on('load', function () {
    doPreloader();
    scheduleScrollTriggerRefresh();
  });

})(jQuery);
