import $ from 'jquery'

window.$ = window.jQuery = $

const menu = document.querySelector('[data-js-menu]')
const dropdown = document.querySelector('[data-js-dropdown]')
const submenu = document.querySelector('[data-js-submenu]')
const submenuArrowBtn = document.querySelector('[data-js-submenu-arrow-btn]')
const submenuBackBtn = document.querySelector('[data-js-submenu-back-btn]')
const burgerBtn = document.querySelector('[data-js-burger-btn]')
const closeSubmenu = document.querySelector('.header-submenu__close-btn')

if (burgerBtn && menu) {
  burgerBtn.addEventListener('click', () => {


    if (menu.classList.contains('is-active')) {
      menuClose()
    } else {
      checkHeaderPosition()
    }

  })
}

const menuOpen = () => {
  if (!menu || !burgerBtn) return

  menu.classList.add('is-active')
  burgerBtn.classList.add('is-active')
  document.body.classList.add('is-lock')
  menuOpenAnimate()
}

const menuClose = () => {
  if (!menu || !burgerBtn) return

  menuCloseAnimate()
  menu.classList.remove('is-active')
  burgerBtn.classList.remove('is-active')
  document.body.classList.remove('is-lock')
}

if (closeSubmenu && dropdown) {
  closeSubmenu.addEventListener('click', () => {
    dropdown.classList.remove('is-active')
    menuClose()
  })
}

const checkHeaderPosition = () => {
  if (window.pageYOffset > 0) {
    window.scrollTo(0, 0)
    requestAnimationFrame(checkHeaderPosition)
  } else {
    menuOpen()
  }
}

const menuOpenAnimate = () => {
  if (!menu) return

  menu.animate([
    { maxHeight: '0' },
    { maxHeight: `${menu.scrollHeight}px` },
  ], 300)
}

const menuCloseAnimate = () => {
  if (!menu) return

  menu.animate([
    { maxHeight: `${menu.scrollHeight}px` },
    { maxHeight: '0' },
  ], 300)
}



const dropdownEnter = e => {
  if (e.pointerType === 'mouse') {
    dropdownOpen()
  }
}

const dropdownLeave = e => {
  if (e.pointerType === 'mouse') {
    dropdownClose()
  }
}

if (submenuArrowBtn && dropdown) {
  submenuArrowBtn.addEventListener('click', e => {
    if (dropdown.classList.contains('is-active')) {
      dropdownClose()
    } else {
      dropdownOpen()
    }
  })
}

document.addEventListener('click', e => {
  if (dropdown && !dropdown.contains(e.target)) {
    dropdownClose()
  }
})

if (submenuBackBtn && dropdown) {
  submenuBackBtn.addEventListener('click', e => {
    dropdownClose()
  })
}

const dropdownOpen = () => {
  if (!dropdown || !submenu) return

  dropdown.classList.add('is-active')
  submenu.style.visibility = 'visible'
}
const dropdownClose = () => {
  if (!dropdown || !submenu) return

  dropdown.classList.remove('is-active')
  setTimeout(() => {
    submenu.removeAttribute('style')
  }, 300)
}


const mediaQuery = window.matchMedia('(max-width: 992px)')

function handleChange(e) {
  if (!dropdown) {
    return
  }

  if (e.matches) {
    dropdown.removeEventListener('pointerenter', dropdownEnter)
    dropdown.removeEventListener('pointerleave', dropdownLeave)

    if (dropdown.classList.contains('is-active')) {
      dropdownClose()
    }
  } else {
    dropdown.addEventListener('pointerenter', dropdownEnter)
    dropdown.addEventListener('pointerleave', dropdownLeave)

    if (menu.classList.contains('is-active')) {
      menuClose()
    }
    if (dropdown.classList.contains('is-active')) {
      dropdownClose()
    }
    if (filter && filter.classList.contains('is-active')) {
      filter.classList.remove('is-active')
      document.body.classList.remove('is-lock')
    }
  }
}


import Swiper from 'swiper'
import { Navigation, Pagination, EffectFade } from 'swiper/modules'
Swiper.use([Navigation, Pagination, EffectFade])

const heroSlider = document.querySelector('.hero__slider')
const categorySlider = document.querySelector('.category__slider')
const popsSliders = document.querySelectorAll('.pops__slider')
const reviewsSlider = document.querySelector('.reviews__slider')
const cardSlider = document.querySelector('.card__slider')
const goodsSlider = document.querySelector('.goods__slider')
const servicesSlider = document.querySelector('.services__slider')
const newsSlider = document.querySelector('.news__slider')

if (heroSlider) {
  new Swiper(heroSlider, {
    wrapperClass: 'hero__slides',
    slideClass: 'hero__slide',
    slideActiveClass: 'hero__slide--active',
    pagination: {
      el: '.hero__bullets',
      type: 'bullets',
      bulletClass: 'hero__bullet',
      bulletActiveClass: 'hero__bullet--active',
      clickable: true
    },
    effect: 'fade',
    fadeEffect: {
      crossFade: true
    },
  })
}
if (categorySlider) {
  new Swiper(categorySlider, {
    wrapperClass: 'category__slides',
    slideClass: 'category__slide',
    slidesPerView: 1,
    spaceBetween: 12,
    navigation: {
      prevEl: '.category__arrow--prev',
      nextEl: '.category__arrow--next',
      disabledClass: 'category__arrow--disabled'
    },
    breakpoints: {
      769: {
        slidesPerView: 2,
        spaceBetween: 12
      },
      993: {
        slidesPerView: 3,
        spaceBetween: 24
      },
      1201: {
        slidesPerView: 4,
        spaceBetween: 24,
      }
    }
  })
}
const slidersPops = []
let sliderPops
popsSliders.forEach(popsSlider => {
  sliderPops = new Swiper(popsSlider, {
    wrapperClass: 'pops__slides',
    slideClass: 'pops__slide',
    slidesPerView: 2,
    spaceBetween: 12,
    navigation: {
      prevEl: popsSlider.querySelector('.pops__arrow--prev'),
      nextEl: popsSlider.querySelector('.pops__arrow--next'),
      disabledClass: 'pops__arrow--disabled'
    },
    breakpoints: {
      769: {
        slidesPerView: 3,
        spaceBetween: 12
      },
      993: {
        slidesPerView: 4,
        spaceBetween: 24
      },
      1201: {
        slidesPerView: 5,
        spaceBetween: 24,
      }
    }
  })
  slidersPops.push(sliderPops)
})

const tabPopsBtns = document.querySelectorAll('.pops__tab-btn')
let tabPopActive

tabPopsBtns.forEach((tabPopsBtn, i) => {
  if (tabPopsBtn.classList.contains('is-active')) {
    tabPopActive = i
  }
  tabPopsBtn.addEventListener('click', () => {
    tabPopsBtns[tabPopActive].classList.remove('is-active')
    tabPopsBtns[i].classList.add('is-active')
    popsSliders[tabPopActive].classList.remove('is-active')
    popsSliders[i].classList.add('is-active')
    slidersPops[i].slideTo(0)
    slidersPops[i].update()
    tabPopActive = i
  })
})
if (reviewsSlider) {
  new Swiper(reviewsSlider, {
    wrapperClass: 'reviews__slides',
    slideClass: 'reviews__slide',
    slidesPerView: 1,
    spaceBetween: 12,
    navigation: {
      prevEl: '.reviews__arrow--prev',
      nextEl: '.reviews__arrow--next',
      disabledClass: 'reviews__arrow--disabled'
    },
    breakpoints: {
      769: {
        slidesPerView: 2,
        spaceBetween: 12
      },
      993: {
        slidesPerView: 2,
        spaceBetween: 24
      },
    }
  })
}
if (cardSlider) {
  const cardPreview = new Swiper('.card-preview__slider', {
    wrapperClass: 'card-preview__slides',
    slideClass: 'card-preview__slide',
    slideActiveClass: 'card-preview__slide--active',
    slidesPerView: 4,
    spaceBetween: 12,
    watchSlidesProgress: true,
    slideVisibleClass: 'card-preview__slide--visible',
    navigation: {
      prevEl: '.card-preview__arrow--prev',
      nextEl: '.card-preview__arrow--next'
    },
    breakpoints: {
      993: {
        direction: 'vertical',
      }
    }
  })

  const SliderCard = new Swiper(cardSlider, {
    wrapperClass: 'card__slides',
    slideClass: 'card__slide',
    slideActiveClass: 'card__slide--active',
    pagination: {
      el: '.card__bullets',
      type: 'bullets',
      bulletClass: 'card__bullet',
      bulletActiveClass: 'card__bullet--active',
      clickable: true
    },
    effect: 'fade',
    fadeEffect: {
      crossFade: true
    },
    on: {
      init: function () {
        cardPreview.slides[this.activeIndex].classList.add('card-preview__slide--focus')
      },
    }
  })

  SliderCard.on('slideChange', () => {
    cardPreview.slides[SliderCard.previousIndex].classList.remove('card-preview__slide--focus')
    cardPreview.slides[SliderCard.activeIndex].classList.add('card-preview__slide--focus')
    if (!cardPreview.slides[SliderCard.activeIndex].classList.contains('card-preview__slide--visible')) {
      if (SliderCard.activeIndex - SliderCard.previousIndex > 0) {
        cardPreview.slideNext()
      } else {
        cardPreview.slidePrev()
      }
    }
  })

  cardPreview.slides.forEach((cardSlide, i) => {
    cardSlide.addEventListener('click', () => {
      SliderCard.slideTo(i)
    })
  })
}
if (goodsSlider) {
  let SliderGoods

  const SliderGoodsSet = {
    wrapperClass: 'goods__slides',
    slideClass: 'goods__slide',
    slidesPerView: 1,
    spaceBetween: 12,
    breakpoints: {
      769: {
        slidesPerView: 2,
        spaceBetween: 12
      }
    }
  }

  const SliderGoodsStart = e => {
    if (e.matches) {
      SliderGoods = new Swiper(goodsSlider, SliderGoodsSet)
    }
  }

const SliderGoodsChange = e => {
    if (e.matches) {
      SliderGoods = new Swiper(goodsSlider, SliderGoodsSet)
    } else if (SliderGoods) {
      SliderGoods.destroy()
    }
  }

  SliderGoodsStart(mediaQuery)
  mediaQuery.addEventListener('change', SliderGoodsChange)
}
if (servicesSlider) {
  let SliderServices

  const SliderServicesSet = {
    wrapperClass: 'services__slides',
    slideClass: 'services__slide',
    slidesPerView: 1,
    spaceBetween: 12,
    breakpoints: {
      769: {
        slidesPerView: 2,
        spaceBetween: 12
      }
    }
  }

  const SliderServicesStart = e => {
    if (e.matches) {
      SliderServices = new Swiper(servicesSlider, SliderServicesSet)
    }
  }

const SliderServicesChange = e => {
    if (e.matches) {
      SliderServices = new Swiper(servicesSlider, SliderServicesSet)
    } else if (SliderServices) {
      SliderServices.destroy()
    }
  }

  SliderServicesStart(mediaQuery)
  mediaQuery.addEventListener('change', SliderServicesChange)
}
if (newsSlider) {
  let SliderNews

  const SliderNewsSet = {
    wrapperClass: 'news__slides',
    slideClass: 'news__slide',
    slidesPerView: 1,
    spaceBetween: 12,
    breakpoints: {
      769: {
        slidesPerView: 2,
        spaceBetween: 12
      }
    }
  }

  const SliderNewsStart = e => {
    if (e.matches) {
      SliderNews = new Swiper(newsSlider, SliderNewsSet)
    }
  }

const SliderNewsChange = e => {
    if (e.matches) {
      SliderNews = new Swiper(newsSlider, SliderNewsSet)
    } else if (SliderNews) {
      SliderNews.destroy()
    }
  }

  SliderNewsStart(mediaQuery)
  mediaQuery.addEventListener('change', SliderNewsChange)
}

import noUiSlider from 'nouislider'

const range = document.querySelector('.filter__range-slider')

if (range) {
  noUiSlider.create(range, {
    start: [100, 16800],
    connect: true,
    step: 1,
    range: {
      'min': [100],
      'max': [16800]
    }
  })

  const inputs = document.querySelectorAll('.filter__range-input')

  range.noUiSlider.on('update', (values, handle) => {
    inputs[handle].value = Math.round(values[handle])

  })

  inputs.forEach((input, i) => {
    input.addEventListener('change', e => {
      setRange(i, input.value)
    })
  })

  const setRange = (i, value) => {
    let arr = [null, null]
    arr[i] = value
    range.noUiSlider.set(arr)
  }
}

// Modal


const modalWrapper = document.querySelector('.modal')

const modalBtns = document.querySelectorAll('[data-modal-path]')
const modals = document.querySelectorAll('[data-modal-target]')
const modalCloseBtns = document.querySelectorAll('.modal-window__close-btn')
const modalOverlay = document.querySelector('.modal__overlay')


modalBtns.forEach(modalBtn => {
  modalBtn.addEventListener('click', e => {
    let path = modalBtn.getAttribute('data-modal-path')
    let modal = modalWrapper && modalWrapper.querySelector(`[data-modal-target="${path}"]`)


    if (modal) {
      OpenModal(modal)
    }
  })
})


if (modalOverlay) {
  modalOverlay.addEventListener('click', e => {
    if (e.target == modalOverlay) {
      modals.forEach(modal => {
        if (modal.classList.contains('is-active')) {
          CloseModal(modal)
        }
      })
    }
  })
}

modalCloseBtns.forEach(modalCloseBtn => {
  modalCloseBtn.addEventListener('click', e => {
    CloseModal(modalCloseBtn.closest('[data-modal-target]'))
  })
})


const OpenModal = (modal) => {
  if (!modalWrapper || !modal) return

  modalWrapper.classList.add('is-active')
  modalWrapper.style.display = 'block'
  modalWrapper.animate([
    { opacity: 0 },
    { opacity: 1 }
  ], 300)

  modal.classList.add('is-active')
  document.body.classList.add('is-lock')
}

const CloseModal = (modal) => {
  if (!modalWrapper || !modal) return

  modalWrapper.classList.remove('is-active')
  modalWrapper.animate([
    { opacity: 1 },
    { opacity: 0 }
  ], 300)
  setTimeout(() => modalWrapper.removeAttribute('style'), 300)
  modal.classList.remove('is-active')
  document.body.classList.remove('is-lock')
}

// tabs

const TabsCardBtns = document.querySelectorAll('[data-js-card-tab-btn]')
let TabCardActive
const TabsCardItems = document.querySelectorAll('[data-js-card-tab-item]')

TabsCardBtns.forEach((TabsCardBtn, i) => {
  if (TabsCardBtn.classList.contains('is-active')) {
    TabCardActive = i
  }
  TabsCardBtn.addEventListener('click', () => {
    TabsCardBtns[TabCardActive].classList.remove('is-active')
    TabsCardBtns[i].classList.add('is-active')
    TabsCardItems[TabCardActive].classList.remove('is-active')
    TabsCardItems[i].classList.add('is-active')
    TabCardActive = i
  })
})

const filterExpandedBtns = document.querySelectorAll('.filter__item-btn')
const filterExpandedEls = document.querySelectorAll('.filter__item-content')

filterExpandedBtns.forEach((filterExpandedBtn, i) => {
  filterExpandedBtn.addEventListener('click', () => {
    if (filterExpandedEls[i].classList.contains('is-hide')) {
      filterExpandedEls[i].animate([
        { maxHeight: '0' },
        { maxHeight: `${filterExpandedEls[i].scrollHeight}px` },
      ], 300)
      filterExpandedEls[i].classList.remove('is-hide')
      filterExpandedBtn.classList.remove('is-hide')
    } else {
      filterExpandedEls[i].animate([
        { maxHeight: `${filterExpandedEls[i].scrollHeight}px` },
        { maxHeight: '0' },
      ], 300)
      filterExpandedEls[i].classList.add('is-hide')
      filterExpandedBtn.classList.add('is-hide')
    }
  })
})

// filter 

const filterBtn = document.querySelector('.catalog__filter-btn')
const filter = document.querySelector('.filter')
const filterCloseBtn = document.querySelector('.filter__close-btn')

if (filterBtn && filter && filterCloseBtn) {
  filterBtn.addEventListener('click', () => {
    filter.classList.add('is-active')
    document.body.classList.add('is-lock')
  })
  filterCloseBtn.addEventListener('click', () => {
    filter.classList.remove('is-active')
    document.body.classList.remove('is-lock')
  })
}
mediaQuery.addEventListener('change', handleChange)
handleChange(mediaQuery)

const counters = document.querySelectorAll('[data-js-counter]')
const counterPlus = document.querySelectorAll('[data-js-counter-plus]')
const counterMinus = document.querySelectorAll('[data-js-counter-minus]')

counters.forEach((counter, i) => {
  if (!counterPlus[i] || !counterMinus[i]) return

  counterPlus[i].addEventListener('click', () => {
    ++counter.value
  })
  counterMinus[i].addEventListener('click', () => {
    if (counter.value > 1) {
      --counter.value
    }

  })
})
const tel = document.querySelectorAll('input[type="tel"]')

import Inputmask from '../../node_modules/inputmask/dist/inputmask.es6.js'


Inputmask({
  'mask': '+7 999 999 99 99',
  'placeholder': ' ',
  showMaskOnHover: false,
  showMaskOnFocus: false
}).mask(tel)

// MAP

const map = document.querySelector('#map')

function init() {
  let map = new ymaps.Map('map', {
    center: [61.789493799140565, 34.37699452169603],
    zoom: 17
  })
  map.controls.remove('geolocationControl')
  map.controls.remove('searchControl')
  map.controls.remove('trafficControl')
  map.controls.remove('typeSelector')
  map.controls.remove('fullscreenControl')
  map.controls.remove('zoomControl')
  map.controls.remove('rulerControl')
  map.behaviors.disable(['scrollZoom'])

}

const mapObserver = new IntersectionObserver(
  (entries, observer) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        const script = document.createElement('script')
        script.setAttribute('src', 'https://api-maps.yandex.ru/2.1/?apikey=7f2530f3-8b65-4db6-a022-cf3ac856e6b5&lang=ru_RU')
        script.onload = () => ymaps.ready(init)
        document.body.appendChild(script)
        observer.unobserve(entry.target)

      }
    })
  }
)
if (map) {
  mapObserver.observe(map)
}

// tabs

const tabBtns = document.querySelectorAll('[data-tab-btn]')
const tabEls = document.querySelectorAll('[data-tab-item]')
let tabActiveIndex 

tabBtns.forEach((tabBtn, i) => {
  if(tabBtn.classList.contains('is-active')) {
    tabActiveIndex = i
  }
  tabBtn.addEventListener('click', () => {
    tabBtns[tabActiveIndex].classList.remove('is-active')
    tabEls[tabActiveIndex].classList.remove('is-active')
    tabBtn.classList.add('is-active')
    tabEls[i].classList.add('is-active')
    tabActiveIndex = i
  })
})
