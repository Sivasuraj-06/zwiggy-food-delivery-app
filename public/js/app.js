/* Zwiggy customer app: Alpine.js on top of the JSON API (/api/v1). Hash routes, no build step. */
(() => {
  const API = '/api/v1';

  const STATUS_LABEL = {
    PENDING_PAYMENT: 'Waiting for payment',
    PLACED: 'Placed',
    ACCEPTED: 'Accepted',
    PREPARING: 'Preparing',
    OUT_FOR_DELIVERY: 'On the way',
    DELIVERED: 'Delivered',
    CANCELLED: 'Cancelled',
  };
  const STEPS = ['PLACED', 'ACCEPTED', 'PREPARING', 'OUT_FOR_DELIVERY', 'DELIVERED'];
  const TERMINAL = ['DELIVERED', 'CANCELLED'];
  const CUSTOMER_CANCELLABLE = ['PENDING_PAYMENT', 'PLACED'];

  const storage = {
    get(key) { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* private mode */ } },
    del(key) { try { localStorage.removeItem(key); } catch { /* private mode */ } },
  };

  // ---- maps (Leaflet, loaded only on the screens that show a map) ----
  const maps = {};
  let leafletLoading = null;
  const loadLeaflet = () => {
    if (window.L) return Promise.resolve();
    if (leafletLoading) return leafletLoading;
    leafletLoading = new Promise((resolve, reject) => {
      const css = document.createElement('link');
      css.rel = 'stylesheet'; css.href = '/vendor/leaflet/leaflet.css';
      document.head.appendChild(css);
      const js = document.createElement('script');
      js.src = '/vendor/leaflet/leaflet.js';
      js.onload = () => resolve();
      js.onerror = () => { leafletLoading = null; reject(new Error('map library')); };
      document.head.appendChild(js);
    });
    return leafletLoading;
  };
  const PIN_SVG = {
    home: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="#14204a" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"><path d="M3 11l9-8 9 8v10H3z" fill="#ffb52e"/><path d="M10 21v-6h4v6"/></svg>',
    bike: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="#14204a" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"><circle cx="6" cy="17" r="3" fill="#fff7e3"/><circle cx="18" cy="17" r="3" fill="#fff7e3"/><path d="M6 17h5l3-8h3M14 9l-1-3h-2" fill="none"/><path d="M11 17l3-8" /></svg>',
  };

  class ApiError extends Error {
    constructor(status, code, message, details) {
      super(message);
      this.status = status;
      this.code = code;
      this.details = details || {};
    }
  }

  const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
  // Laravel can send a list as [..] or {data: [..]}; accept both so a shape change never breaks a page.
  const list = (v) => (Array.isArray(v) ? v : (v && Array.isArray(v.data) ? v.data : []));

  const emptyCart = () => ({ restaurant_id: null, items: [], pricing: null });

  document.addEventListener('alpine:init', () => {
    Alpine.data('zwiggy', () => ({
      // ---- session ----
      auth: { access: null, refresh: null },
      user: null,
      next: null,
      _refreshing: null,

      // ---- routing ----
      route: { name: 'home', params: {}, query: {} },

      // ---- catalogue ----
      directory: [],
      cuisines: [],
      restaurants: [],
      dishHits: [],
      searchText: '',
      filters: { q: '', cuisine: '', open: false, top: false, sort: 'rating', radius: '' },
      geo: { lat: null, lng: null, state: 'off' },
      profile: { name: '', phone: '', saving: false, errors: {} },
      pw: { current_password: '', password: '', password_confirmation: '', saving: false, errors: {} },
      addrEdit: null,          // the address being added or edited on the profile page, or null
      addrEditErrors: {},
      addrBusy: false,
      suggest: { open: false, items: [], active: -1, busy: false },
      scrolled: false,
      bump: false,
      menuQuery: '',
      activeCat: 0,
      restaurant: null,
      menuGroups: [],
      notFound: false,
      loading: { home: false, restaurant: false, orders: false, order: false, checkout: false },

      // ---- cart & checkout ----
      cart: emptyCart(),
      coupon: '',
      couponInput: '',
      couponError: '',
      addresses: [],
      addressId: null,
      showAddressForm: false,
      addressForm: { label: 'Home', line1: '', line2: '', city: '', pincode: '', phone: '', latitude: null, longitude: null },
      addressErrors: {},
      payMethod: 'cod',
      eco: false,
      placing: false,
      checkoutError: '',
      orderKey: null,
      sheetOpen: false,

      // ---- orders ----
      orders: [],
      order: null,
      tracking: null,
      trackInfo: null,
      payInfo: null,
      reviewRating: 0,
      reviewComment: '',
      reviewDone: false,
      reviewError: '',
      _poll: null,
      cancelling: false,
      payLoading: false,

      // ---- restaurant kitchen ----
      kitchen: { restaurants: [], orders: [], tab: 'new', section: 'orders', menu: [], menuRestaurantId: null, loading: false, seen: null, dish: null, dishErrors: {}, dishBusy: false },

      // ---- admin ----
      admin: { days: 30, summary: null, daily: [], staff: { restaurants: [], couriers: [] }, applications: { restaurants: [], couriers: [] }, loading: false, deciding: null },

      // ---- courier ----
      courier: { available: [], mine: [], loading: false, sharing: false, simulating: false },
      _geo: null,
      busyOrder: null,
      _verifyWatch: null,

      // ---- auth forms ----
      form: { name: '', email: '', phone: '', password: '', password_confirmation: '', latitude: null, longitude: null },
      formError: '',
      formErrors: {},
      busy: false,
      formDone: '',
      applied: null,

      // ---- ui ----
      toasts: [],
      modal: null,

      // =========================================================
      // lifecycle
      // =========================================================
      // ---- restaurant page: filter the menu, jump between categories, highlight where you are ----
      get filteredGroups() {
        const q = this.menuQuery.trim().toLowerCase();
        if (!q) return this.menuGroups;
        return this.menuGroups
          .map((g) => ({ name: g.name, items: g.items.filter((d) => (d.name + ' ' + (d.description || '')).toLowerCase().includes(q)) }))
          .filter((g) => g.items.length);
      },
      get heroImages() {
        if (!this.restaurant) return [];
        if (this.restaurant.image) return [this.restaurant.image];
        return this.menuGroups.flatMap((g) => g.items).map((d) => d.image).filter(Boolean).slice(0, 3);
      },
      scrollToCat(i) {
        const el = document.getElementById('cat-' + i);
        if (!el) return;
        const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - 150, behavior: reduce ? 'auto' : 'smooth' });
      },
      bindSpy() {
        if (this._spy) window.removeEventListener('scroll', this._spy);
        this._spy = () => {
          if (this.route.name !== 'restaurant') return;
          let current = 0;
          this.filteredGroups.forEach((g, i) => {
            const el = document.getElementById('cat-' + i);
            if (el && el.getBoundingClientRect().top < 170) current = i;
          });
          this.activeCat = current;
        };
        window.addEventListener('scroll', this._spy, { passive: true });
      },

      async init() {
        window.addEventListener('scroll', () => { this.scrolled = window.scrollY > 6; }, { passive: true });
        this.$watch('cartCount', (n, o) => { if (n > o) { this.bump = true; setTimeout(() => { this.bump = false; }, 400); } });
        const saved = storage.get('zw.auth');
        if (saved && saved.access && saved.user) {
          this.auth = { access: saved.access, refresh: saved.refresh };
          this.user = saved.user;
        }
        window.addEventListener('hashchange', () => this.onRoute());
        // The verify dialog notices by itself when the email link was opened (no "I've verified it" button needed).
        this.$watch('modal', (m) => { if (m && m.type === 'verify') this.startVerifyWatch(); else this.stopVerifyWatch(); });
        document.addEventListener('visibilitychange', () => {
          if (!document.hidden && this.modal && this.modal.type === 'verify') this.checkVerified(true);
        });
        this.loadGeo();
        this.loadDirectory();
        if (this.isCustomer) this.loadCart();
        await this.onRoute();
      },

      get isCustomer() { return this.user && this.user.role === 'customer'; },
      // Every role has its own screens. An admin does not double as a kitchen or a courier.
      get isOwner() { return !!this.user && this.user.role === 'owner'; },
      get isCourier() { return !!this.user && this.user.role === 'delivery'; },
      get isAdmin() { return !!this.user && this.user.role === 'admin'; },
      get homePath() {
        if (this.isOwner) return '/kitchen';
        if (this.isCourier) return '/deliveries';
        if (this.isAdmin) return '/admin';
        return '/';
      },
      /** Which login page the current screen belongs to: customer, restaurant, delivery or admin. */
      get portal() {
        if (this.route.params && this.route.params.portal) return this.route.params.portal;
        return 'customer';
      },
      loginPathFor(portal) {
        return { restaurant: '/restaurant/login', delivery: '/delivery/login', admin: '/admin/login' }[portal] || '/login';
      },
      portalCopy_customer() { return ['Follow your order until it reaches your door', 'Pay online or in cash on delivery', 'Cancelled and paid? The refund goes back to you']; },
      get portalCopy() {
        return {
          customer: { title: 'Log in', sub: 'Welcome back. Your bill and orders are waiting.', line: 'Hot food from the kitchens near you.', points: ['Follow your order until it reaches your door', 'Pay online or in cash on delivery', 'Cancelled and paid? The refund goes back to you'], page: 'Log in | Zwiggy' },
          restaurant: { title: 'Restaurant login', sub: 'Manage new orders, your kitchen status and your menu.', line: 'Your kitchen, your orders.', points: ['Accept orders the moment they arrive', 'Pause orders when you are busy', 'Mark dishes sold out in one tap'], page: 'Restaurant login | Zwiggy' },
          delivery: { title: 'Delivery partner login', sub: 'See orders ready for pickup and the ones you are carrying.', line: 'Pick up. Deliver. Repeat.', points: ['Orders waiting for a courier, live', 'Share your location with the customer', 'Mark each drop as delivered'], page: 'Delivery partner login | Zwiggy' },
          admin: { title: 'Admin login', sub: 'Sales, restaurants and delivery partners in one place.', line: 'The whole platform at a glance.', points: ['Revenue and orders by day', 'Top restaurants', 'Every restaurant owner and courier'], page: 'Admin login | Zwiggy' },
        }[this.portal];
      },
      get cartCount() { return this.cart.items.reduce((n, i) => n + i.quantity, 0); },
      get cartTotal() { return this.cart.pricing ? this.cart.pricing.total_paise : 0; },
      get resultsTitle() {
        if (this.filters.q) return 'Restaurants matching \u201c' + this.filters.q + '\u201d';
        if (this.filters.cuisine) return this.filters.cuisine + ' restaurants';
        return 'Restaurants near you';
      },
      get steps() { return STEPS.map((key) => ({ key, label: STATUS_LABEL[key] })); },

      // =========================================================
      // helpers used by templates
      // =========================================================
      /** Amounts are stored as integer paise and always shown in rupees. `fixed` forces two decimals (bills). */
      moneyFixed(paise) { return this.money(paise, true); },
      money(paise, fixed) {
        const rupees = (paise || 0) / 100;
        return '\u20B9' + rupees.toLocaleString('en-IN', {
          minimumFractionDigits: (fixed || !Number.isInteger(rupees)) ? 2 : 0,
          maximumFractionDigits: 2,
        });
      },
      img(path) {
        if (!path) return '';
        return /^(https?:)?\//.test(path) ? path : '/' + path;
      },
      statusLabel(status) { return STATUS_LABEL[status] || status; },
      pillClass(status) {
        if (status === 'DELIVERED') return 'pill--good';
        if (status === 'CANCELLED') return 'pill--bad';
        if (status === 'PENDING_PAYMENT') return '';
        return 'pill--live';
      },
      when(iso) {
        if (!iso) return '';
        return new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
      },
      clock(iso) {
        return iso ? new Date(iso).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' }) : '';
      },
      restaurantById(id) { return this.directory.find((r) => r.id === id) || null; },
      restaurantName(id) { const r = this.restaurantById(id); return r ? r.name : 'the restaurant'; },
      restaurantImage(id) { const r = this.restaurantById(id); return r ? this.img(r.logo || r.image) : ''; },
      qty(menuItemId) {
        const line = this.cart.items.find((i) => i.menu_item_id === menuItemId);
        return line ? line.quantity : 0;
      },
      fieldError(errors, name) { return errors && errors[name] ? errors[name][0] : ''; },
      itemSummary(order) {
        if (!order.items || !order.items.length) return '';
        const first = order.items[0].quantity + ' \u00D7 ' + order.items[0].name;
        return order.items.length > 1 ? first + ' and ' + (order.items.length - 1) + ' more' : first;
      },
      stepClass(index) {
        if (!this.order) return '';
        const status = this.order.status;
        if (status === 'DELIVERED') return 'tracker__step--done';
        const current = STEPS.indexOf(status);
        if (current === -1) return '';
        if (index < current) return 'tracker__step--done';
        return index === current ? 'tracker__step--now' : '';
      },
      isDone(index) { return this.stepClass(index) === 'tracker__step--done'; },
      get canCancel() { return this.order && CUSTOMER_CANCELLABLE.includes(this.order.status); },
      get isTerminal() { return this.order && TERMINAL.includes(this.order.status); },
      get etaText() {
        if (!this.order || !this.order.eta_minutes || !this.order.eta_minutes.min) return '';
        return this.order.eta_minutes.min + ' to ' + this.order.eta_minutes.max + ' minutes';
      },

      // =========================================================
      // api client
      // =========================================================
      async request(path, opts = {}) {
        const send = () => {
          const headers = { Accept: 'application/json', ...(opts.headers || {}) };
          const isForm = typeof FormData !== 'undefined' && opts.body instanceof FormData;
          if (opts.body !== undefined && !isForm) headers['Content-Type'] = 'application/json';
          if (this.auth.access && opts.auth !== false) headers.Authorization = 'Bearer ' + this.auth.access;
          return fetch(API + path, {
            method: opts.method || 'GET',
            headers,
            body: opts.body === undefined ? undefined : (isForm ? opts.body : JSON.stringify(opts.body)),
            signal: opts.signal,
          });
        };

        let res;
        try {
          res = await send();
          if (res.status === 401 && this.auth.refresh && opts.auth !== false) {
            if (await this.refreshTokens()) {
              res = await send();
            } else {
              this.endSession();
            }
          }
        } catch (e) {
          if (e.name === 'AbortError') throw e;
          throw new ApiError(0, 'NETWORK', 'Can\u2019t reach the server. Check your connection and try again.');
        }

        if (opts.raw) return res;
        if (res.status === 204) return null;

        const json = await res.json().catch(() => null);
        if (!res.ok) {
          const err = (json && json.error) || {};
          throw new ApiError(res.status, err.code, err.message || 'Something went wrong. Try again.', err.details);
        }
        return json;
      },

      /** One refresh at a time: parallel 401s share the same attempt (the server rotates refresh tokens). */
      refreshTokens() {
        if (this._refreshing) return this._refreshing;
        this._refreshing = (async () => {
          try {
            const res = await fetch(API + '/auth/refresh', {
              method: 'POST',
              headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
              body: JSON.stringify({ refresh_token: this.auth.refresh }),
            });
            if (!res.ok) return false;
            const { data } = await res.json();
            this.auth = { access: data.access_token, refresh: data.refresh_token };
            this.persist();
            return true;
          } catch {
            return false;
          } finally {
            this._refreshing = null;
          }
        })();
        return this._refreshing;
      },

      persist() { storage.set('zw.auth', { access: this.auth.access, refresh: this.auth.refresh, user: this.user }); },

      endSession() {
        this.stopStream();
        this.stopSharing();
        this.auth = { access: null, refresh: null };
        this.user = null;
        this.cart = emptyCart();
        this.orders = [];
        this.order = null;
        storage.del('zw.auth');
      },

      handleError(e) {
        if (e.name === 'AbortError') return;
        if (e.code === 'EMAIL_NOT_VERIFIED') { this.modal = { type: 'verify' }; return; }
        if (e.status === 401) { this.toast('Your session ended. Log in again.', true); this.go(this.loginPathFor(this.routePortal())); return; }
        this.toast(e.message, true);
      },

      // =========================================================
      // routing
      // =========================================================
      go(path) { location.hash = '#' + path; },

      /** The portal a signed-in screen belongs to, so an expired session lands on the right login page. */
      routePortal() {
        return { kitchen: 'restaurant', deliveries: 'delivery', admin: 'admin' }[this.route.name] || 'customer';
      },

      parseHash() {
        const raw = location.hash.replace(/^#/, '') || '/';
        const [path, qs] = raw.split('?');
        const parts = path.split('/').filter(Boolean);
        const query = Object.fromEntries(new URLSearchParams(qs || ''));
        if (parts.length === 0) return { name: 'home', params: {}, query };
        if (parts[0] === 'r' && parts[1]) return { name: 'restaurant', params: { slug: parts[1] }, query };
        if (parts[0] === 'checkout') return { name: 'checkout', params: {}, query };
        if (parts[0] === 'orders' && parts[1]) return { name: 'order', params: { id: parts[1] }, query };
        if (parts[0] === 'orders') return { name: 'orders', params: {}, query };
        if (parts[0] === 'login') return { name: 'login', params: { portal: 'customer' }, query };
        if (parts[0] === 'restaurant' && parts[1] === 'login') return { name: 'login', params: { portal: 'restaurant' }, query };
        if (parts[0] === 'delivery' && parts[1] === 'login') return { name: 'login', params: { portal: 'delivery' }, query };
        if (parts[0] === 'partner' && (parts[1] === 'restaurant' || parts[1] === 'delivery')) return { name: 'apply', params: { kind: parts[1] }, query };
        if (parts[0] === 'admin' && parts[1] === 'login') return { name: 'login', params: { portal: 'admin' }, query };
        if (parts[0] === 'admin') return { name: 'admin', params: {}, query };
        if (parts[0] === 'register') return { name: 'register', params: { portal: 'customer' }, query };
        if (parts[0] === 'verified') return { name: 'verified', params: {}, query };
        if (parts[0] === 'forgot') return { name: 'forgot', params: {}, query };
        if (parts[0] === 'reset') return { name: 'reset', params: {}, query };
        if (parts[0] === 'profile') return { name: 'profile', params: {}, query };
        if (parts[0] === 'kitchen') return { name: 'kitchen', params: {}, query };
        if (parts[0] === 'deliveries') return { name: 'deliveries', params: {}, query };
        return { name: 'notfound', params: {}, query };
      },

      async onRoute() {
        this.stopStream();
        this.sheetOpen = false;
        this.route = this.parseHash();
        window.scrollTo(0, 0);

        const titles = {
          home: 'Zwiggy: food from restaurants near you', checkout: 'Checkout | Zwiggy', orders: 'Your orders | Zwiggy',
          order: 'Your order | Zwiggy', login: 'Log in | Zwiggy', register: 'Sign up | Zwiggy', verified: 'Email verified | Zwiggy', forgot: 'Reset your password | Zwiggy', reset: 'Choose a new password | Zwiggy', kitchen: 'Kitchen | Zwiggy', deliveries: 'Deliveries | Zwiggy', admin: 'Admin | Zwiggy', apply: 'Join Zwiggy | Zwiggy', profile: 'Your profile | Zwiggy', notfound: 'Not found | Zwiggy',
        };
        document.title = titles[this.route.name] || 'Zwiggy';
        if (this.route.name === 'login') document.title = this.portalCopy.page;

        switch (this.route.name) {
          case 'home': return this.loadHome();
          case 'restaurant': return this.loadRestaurant(this.route.params.slug);
          case 'checkout': return this.openCheckout();
          case 'orders': return this.openOrders();
          case 'order': return this.openOrder(this.route.params.id);
          case 'profile': return this.openProfile();
          case 'kitchen': return this.openKitchen();
          case 'deliveries': return this.openDeliveries();
          case 'admin': return this.openAdmin();
          case 'apply':
            this.resetForm();
            if (this.user) this.go(this.homePath);
            return undefined;
          case 'forgot':
          case 'reset':
            this.resetForm();
            if (this.route.query.email) this.form.email = this.route.query.email;
            return undefined;
          case 'verified':
            if (this.user) await this.refreshMe();
            return undefined;
          case 'login':
          case 'register':
            this.resetForm();
            if (this.user) this.go(this.homePath);
            return undefined;
          default: return undefined;
        }
      },

      requireLogin(message, portal) {
        if (this.user) return true;
        this.next = location.hash.replace(/^#/, '') || '/';
        if (message) this.toast(message);
        this.go(this.loginPathFor(portal));
        return false;
      },

      // =========================================================
      // catalogue
      // =========================================================
      async loadDirectory() {
        try {
          const { data } = await this.request('/restaurants?per_page=50', { auth: false });
          this.directory = list(data);
          this.cuisines = [...new Set(this.directory.map((r) => r.cuisine).filter(Boolean))].sort();
        } catch { /* the home page shows its own error */ }
      },

      async loadHome() {
        this.filters = { q: this.route.query.q || '', cuisine: this.route.query.cuisine || '', open: this.route.query.open === '1', top: this.route.query.rating === '4', sort: (['rating', 'newest', 'name'].includes(this.route.query.sort) || (this.route.query.sort === 'distance' && this.geo.state === 'on')) ? this.route.query.sort : 'rating', radius: this.geo.state === 'on' && ['3', '5', '10', '20'].includes(this.route.query.radius) ? this.route.query.radius : '' };
        this.searchText = this.filters.q;
        this.loading.home = true;
        this.dishHits = [];
        try {
          const params = new URLSearchParams({ per_page: '50' });
          if (this.filters.q) params.set('q', this.filters.q);
          if (this.filters.cuisine) params.set('cuisine', this.filters.cuisine);
          if (this.filters.open) params.set('open', '1');
          if (this.filters.top) params.set('min_rating', '4');
          params.set('sort', this.filters.sort);
          if (this.geo.state === 'on') {
            params.set('lat', this.geo.lat); params.set('lng', this.geo.lng);
            if (this.filters.radius) params.set('radius_km', this.filters.radius);
          }
          const { data } = await this.request('/restaurants?' + params, { auth: false });
          this.restaurants = list(data);

          if (this.filters.q.length >= 2) {
            const hits = await this.request('/menu-items/search?q=' + encodeURIComponent(this.filters.q), { auth: false });
            this.dishHits = list(hits);
          }
        } catch (e) {
          this.restaurants = [];
          this.handleError(e);
        } finally {
          this.loading.home = false;
        }
      },

      /** Home filters live in the URL, so every filtered view can be bookmarked and the Back button works. */
      applyFilters(patch) {
        const f = { ...this.filters, ...patch };
        const params = new URLSearchParams();
        if (f.q) params.set('q', f.q);
        if (f.cuisine) params.set('cuisine', f.cuisine);
        if (f.open) params.set('open', '1');
        if (f.top) params.set('rating', '4');
        if (f.sort && f.sort !== 'rating') params.set('sort', f.sort);
        if (f.radius && this.geo.state === 'on') params.set('radius', f.radius);
        this.suggest.open = false;
        this.go('/' + (params.toString() ? '?' + params : ''));
      },
      submitSearch() { this.applyFilters({ q: this.searchText.trim() }); },
      setCuisine(cuisine) { this.applyFilters({ cuisine: cuisine === this.filters.cuisine ? '' : cuisine }); },
      clearFilters() { this.searchText = ''; this.go('/'); },
      get filtersActive() { return !!(this.filters.q || this.filters.cuisine || this.filters.open || this.filters.top || this.filters.radius); },

      // ---- near me ----
      loadGeo() {
        const g = storage.get('zw.geo');
        if (g && Number.isFinite(g.lat) && Number.isFinite(g.lng)) this.geo = { lat: g.lat, lng: g.lng, state: 'on' };
      },
      useMyLocation() {
        if (!navigator.geolocation) { this.toast('This browser can\u2019t share a location.', true); return; }
        this.geo.state = 'asking';
        navigator.geolocation.getCurrentPosition((pos) => {
          this.geo = { lat: +pos.coords.latitude.toFixed(4), lng: +pos.coords.longitude.toFixed(4), state: 'on' };
          storage.set('zw.geo', { lat: this.geo.lat, lng: this.geo.lng });
          this.applyFilters({ sort: 'distance' });
        }, () => {
          this.geo = { lat: null, lng: null, state: 'denied' };
          this.toast('Allow location access to see restaurants near you.', true);
        }, { timeout: 10000, maximumAge: 600000 });
      },
      /** Uses the customer's saved delivery address (default one first) as the point to search around. */
      async useSavedAddress() {
        try {
          { const { data } = await this.request('/addresses'); this.addresses = list(data); }
        } catch { /* handled below */ }
        const pinned = this.addresses.filter((x) => x.latitude !== null && x.latitude !== undefined);
        const a = pinned.find((x) => x.is_default) || pinned[0];
        if (!a) { this.toast('Save an address first. We will place it on the map for you.', true); return; }
        this.geo = { lat: +Number(a.latitude).toFixed(4), lng: +Number(a.longitude).toFixed(4), state: 'on' };
        storage.set('zw.geo', { lat: this.geo.lat, lng: this.geo.lng });
        this.applyFilters({ sort: 'distance' });
      },
      pinRestaurant() {
        if (!navigator.geolocation) { this.toast('This browser can\u2019t share a location.', true); return; }
        navigator.geolocation.getCurrentPosition((pos) => {
          this.form.latitude = +pos.coords.latitude.toFixed(6);
          this.form.longitude = +pos.coords.longitude.toFixed(6);
          this.toast('Restaurant location pinned.');
        }, () => this.toast('Allow location access to pin the restaurant.', true), { timeout: 10000 });
      },
      stopUsingLocation() {
        storage.del('zw.geo');
        this.geo = { lat: null, lng: null, state: 'off' };
        this.applyFilters({ sort: 'rating', radius: '' });
      },
      /** A rough arrival time from the distance: 15 minutes in the kitchen plus the ride. */
      etaFor(r) {
        if (r.distance_km === null || r.distance_km === undefined) return '';
        if (r.distance_km > 25) return '';   // too far to deliver: show the distance only
        return Math.round((15 + 3.5 * r.distance_km) / 5) * 5 + ' min';
      },


      /** Search-as-you-type: restaurants and dishes, keyboard friendly (arrows, Enter, Escape). */
      onSearchInput() {
        clearTimeout(this._suggestTimer);
        this._dismissed = false;
        const q = this.searchText.trim();
        if (q.length < 2) { this.suggest = { open: false, items: [], active: -1, busy: false }; return; }
        this.suggest.busy = true;
        this._suggestTimer = setTimeout(async () => {
          try {
            const [rs, ds] = await Promise.all([
              this.request('/restaurants?per_page=4&q=' + encodeURIComponent(q), { auth: false }),
              this.request('/menu-items/search?q=' + encodeURIComponent(q), { auth: false }),
            ]);
            if (this.searchText.trim() !== q) return;
            const items = [
              ...list(rs.data || rs).slice(0, 4).map((r) => ({ key: 'r' + r.id, kind: 'Restaurant', label: r.name, sub: r.cuisine, thumb: r.logo || (r.previews && r.previews[0]) || '', href: '#/r/' + r.slug })),
              ...list(ds).slice(0, 5).map((d) => ({ key: 'd' + d.id, kind: 'Dish', label: d.name, sub: d.restaurant ? 'from ' + d.restaurant.name : '', thumb: d.image || '', price: d.price_paise, href: this.dishLink(d) })),
            ];
            this.suggest = { open: !this._dismissed, items, active: -1, busy: false };
          } catch { this.suggest.busy = false; }
        }, 220);
      },
      onSearchKey(ev) {
        const n = this.suggest.items.length;
        if (ev.key === 'ArrowDown' && n) { ev.preventDefault(); this.suggest.open = true; this.suggest.active = (this.suggest.active + 1) % n; }
        else if (ev.key === 'ArrowUp' && n) { ev.preventDefault(); this.suggest.active = (this.suggest.active - 1 + n) % n; }
        else if (ev.key === 'Enter' && this.suggest.open && this.suggest.active >= 0) { ev.preventDefault(); this.pickSuggestion(this.suggest.items[this.suggest.active]); }
        else if (ev.key === 'Escape') { this.suggest.open = false; this._dismissed = true; }
      },
      pickSuggestion(item) { this.suggest.open = false; this.go(item.href.replace(/^#/, '')); },
      trySearch(term) { this.searchText = term; this.applyFilters({ q: term }); },

      // images for list cards: an uploaded cover first, otherwise up to three dish photos
      cardImages(r) { return r.image ? [r.image] : (r.previews || []).slice(0, 3); },
      // Drawn food pictures, used wherever a dish or restaurant has no photo of its own.
      foodArt(name, cuisine) {
        const t = (String(name || '') + ' ' + String(cuisine || '')).toLowerCase();
        const rules = [
          ['burger', /burger|sandwich|sub\b|wrap|american/], ['pizza', /pizza|calzone|italian/], ['sushi', /sushi|sashimi|temaki|maki|roll|salmon|japan/],
          ['taco', /taco|burrito|nacho|quesadilla|mexic/], ['noodles', /noodle|pasta|spaghetti|ramen|chow|chinese|thai|asian|soup/],
          ['dessert', /cake|tiramisu|dessert|sweet|jamun|churro|ice cream|brownie|pudding|kheer/], ['drink', /juice|shake|soda|cola|lassi|tea|coffee|drink|mojito|smoothie/],
          ['fries', /fries|chips|nugget|snack|fried|wings/], ['bowl', /biry|rice|curry|masala|dal|paneer|chicken|indian|thali|bowl|salad/],
        ];
        for (const [file, re] of rules) if (re.test(t)) return '/img/food/' + file + '.svg';
        const all = ['bowl', 'burger', 'pizza', 'noodles', 'taco', 'dessert'];
        let h = 0; for (const ch of t) h = (h * 31 + ch.charCodeAt(0)) >>> 0;
        return '/img/food/' + all[h % all.length] + '.svg';
      },
      cuisineImage(c) { return this.foodArt(c, c); },


      dishLink(dish) {
        const r = dish.restaurant ? this.restaurantById(dish.restaurant.id) : null;
        return r ? '#/r/' + r.slug : '#/';
      },

      async loadRestaurant(slug) {
        this.menuQuery = ''; this.activeCat = 0;
        this.restaurant = null;
        this.menuGroups = [];
        this.notFound = false;
        this.loading.restaurant = true;
        try {
          const { data } = await this.request('/restaurants/' + encodeURIComponent(slug), { auth: false });
          this.restaurant = data;
          document.title = data.name + ' | Zwiggy';
          const groups = new Map();
          for (const item of list(data.menu)) {
            const key = item.category || 'Menu';
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(item);
          }
          this.menuGroups = [...groups].map(([name, items]) => ({ name, items }));
          this.$nextTick(() => this.bindSpy());
        } catch (e) {
          if (e.status === 404) this.notFound = true; else this.handleError(e);
        } finally {
          this.loading.restaurant = false;
        }
      },

      // =========================================================
      // auth
      // =========================================================
      resetForm() {
        this.form = { name: '', email: '', phone: '', password: '', password_confirmation: '', owner_name: '', restaurant_name: '', cuisine: '', address: '', description: '', vehicle: 'bike', logoFile: null, logoPreview: '', latitude: null, longitude: null };
        this.applied = null;
        this.formError = '';
        this.formErrors = {};
        this.formDone = '';
        this.busy = false;
      },

      async submitLogin() {
        this.busy = true;
        this.formError = '';
        this.formErrors = {};
        try {
          const { data } = await this.request('/auth/login', {
            method: 'POST', auth: false, body: { email: this.form.email, password: this.form.password, portal: this.portal },
          });
          await this.startSession(data);
        } catch (e) {
          if (e.status === 422) this.formErrors = e.details; else this.formError = e.message;
        } finally {
          this.busy = false;
        }
      },

      async submitApplication() {
        this.busy = true; this.formError = ''; this.formErrors = {};
        const kind = this.route.params.kind;
        const f = this.form;
        const body = kind === 'restaurant'
          ? { owner_name: f.owner_name, email: f.email, phone: f.phone, password: f.password, password_confirmation: f.password_confirmation, restaurant_name: f.restaurant_name, cuisine: f.cuisine, address: f.address, description: f.description || undefined, latitude: f.latitude === null ? undefined : f.latitude, longitude: f.longitude === null ? undefined : f.longitude }
          : { name: f.name, email: f.email, phone: f.phone, password: f.password, password_confirmation: f.password_confirmation, vehicle: f.vehicle };
        try {
          let payload = body;
          if (kind === 'restaurant' && f.logoFile) {
            const fd = new FormData();
            Object.entries(body).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') fd.append(k, v); });
            fd.append('logo', await this.prepareImage(f.logoFile, 600));
            payload = fd;
          }
          await this.request('/partners/' + (kind === 'restaurant' ? 'restaurants' : 'couriers'), { method: 'POST', auth: false, body: payload });
          this.applied = { kind, email: f.email };
        } catch (e) {
          if (e.status === 422) this.formErrors = e.details; else this.formError = e.message;
        } finally { this.busy = false; }
      },

      async submitRegister() {
        this.busy = true;
        this.formError = '';
        this.formErrors = {};
        try {
          const body = { ...this.form };
          if (!body.phone) delete body.phone;
          await this.request('/auth/register', { method: 'POST', auth: false, body });
          const { data } = await this.request('/auth/login', {
            method: 'POST', auth: false, body: { email: this.form.email, password: this.form.password, portal: 'customer' },
          });
          await this.startSession(data, true);
        } catch (e) {
          if (e.status === 422) this.formErrors = e.details; else this.formError = e.message;
        } finally {
          this.busy = false;
        }
      },

      async startSession(data, justRegistered = false) {
        this.auth = { access: data.access_token, refresh: data.refresh_token };
        this.user = data.user;
        this.persist();
        if (this.isCustomer) await this.loadCart();
        if (justRegistered && !this.user.email_verified) this.modal = { type: 'verify' };
        const target = (this.isCustomer ? this.next : null) || this.homePath;
        this.next = null;
        this.go(target);
      },

      async logout() {
        const refresh = this.auth.refresh;
        try { await this.request('/auth/logout', { method: 'POST', body: refresh ? { refresh_token: refresh } : undefined }); } catch { /* already signed out */ }
        const back = this.isCustomer ? '/' : this.loginPathFor({ owner: 'restaurant', delivery: 'delivery', admin: 'admin' }[this.user && this.user.role]);
        this.endSession();
        this.go(back);
        this.toast('You\u2019re logged out.');
      },

      // ---- profile page (every role) ----
      async openProfile() {
        if (!this.user) { this.next = '/profile'; this.go('/login'); return; }
        this.profile = { name: this.user.name || '', phone: this.user.phone || '', saving: false, errors: {} };
        this.pw = { current_password: '', password: '', password_confirmation: '', saving: false, errors: {} };
        this.addrEdit = null;
        if (this.isCustomer) {
          try { const { data } = await this.request('/addresses'); this.addresses = list(data); } catch (e) { this.handleError(e); }
        }
      },
      async saveMyProfile() {
        this.profile.saving = true; this.profile.errors = {};
        try {
          const { data } = await this.request('/auth/profile', { method: 'PATCH', body: { name: this.profile.name, phone: this.profile.phone || null } });
          this.user = data; this.persist();
          this.toast('Profile saved.');
        } catch (e) {
          if (e.status === 422) this.profile.errors = e.details; else this.handleError(e);
        } finally { this.profile.saving = false; }
      },
      async changePassword() {
        this.pw.saving = true; this.pw.errors = {};
        try {
          await this.request('/auth/password', { method: 'PUT', body: { current_password: this.pw.current_password, password: this.pw.password, password_confirmation: this.pw.password_confirmation } });
          const back = this.isCustomer ? '/login' : this.loginPathFor({ owner: 'restaurant', delivery: 'delivery', admin: 'admin' }[this.user && this.user.role]);
          this.endSession();
          this.go(back);
          this.toast('Password changed. Please log in again.');
        } catch (e) {
          if (e.status === 422) this.pw.errors = e.details; else this.handleError(e);
        } finally { this.pw.saving = false; }
      },
      newAddr() { return { id: null, label: 'Home', line1: '', line2: '', city: '', pincode: '', phone: this.user && this.user.phone ? this.user.phone : '', latitude: null, longitude: null, pinned: false }; },
      startAddr(a) {
        this.addrEditErrors = {};
        this.addrEdit = a ? { id: a.id, label: a.label || '', line1: a.line1, line2: a.line2 || '', city: a.city, pincode: a.pincode, phone: a.phone, latitude: a.latitude, longitude: a.longitude, pinned: false } : this.newAddr();
        this.$nextTick(() => { const el = document.getElementById('pa-line1'); if (el) el.focus(); });
      },
      pinEditingAddress() {
        if (!navigator.geolocation) { this.toast('This browser can\u2019t share a location.', true); return; }
        navigator.geolocation.getCurrentPosition((pos) => {
          this.addrEdit.latitude = +pos.coords.latitude.toFixed(6);
          this.addrEdit.longitude = +pos.coords.longitude.toFixed(6);
          this.addrEdit.pinned = true;
          this.toast('Location pinned to this address.');
        }, () => this.toast('Allow location access to pin this address.', true), { timeout: 10000 });
      },
      async saveAddr() {
        const f = this.addrEdit; if (!f) return;
        this.addrBusy = true; this.addrEditErrors = {};
        const body = { label: f.label || 'Home', line1: f.line1, line2: f.line2 || undefined, city: f.city, pincode: f.pincode, phone: f.phone };
        // Keep an existing pin only when the person just re-pinned it. Otherwise the server places the new text on the map.
        if (f.pinned && f.latitude !== null) { body.latitude = f.latitude; body.longitude = f.longitude; }
        try {
          if (f.id) {
            const { data } = await this.request('/addresses/' + f.id, { method: 'PUT', body });
            this.addresses = this.addresses.map((a) => (a.id === data.id ? data : a));
          } else {
            const { data } = await this.request('/addresses', { method: 'POST', body });
            this.addresses = [...this.addresses.map((a) => (data.is_default ? { ...a, is_default: false } : a)), data];
          }
          this.addrEdit = null;
          this.toast('Address saved.');
        } catch (e) {
          if (e.status === 422) this.addrEditErrors = e.details; else this.handleError(e);
        } finally { this.addrBusy = false; }
      },
      async makeDefaultAddr(a) {
        try {
          await this.request('/addresses/' + a.id + '/default', { method: 'POST' });
          this.addresses = this.addresses.map((x) => ({ ...x, is_default: x.id === a.id }));
          this.toast('Default address changed.');
        } catch (e) { this.handleError(e); }
      },
      async deleteAddr(a) {
        if (!window.confirm('Delete this address?')) return;
        try {
          await this.request('/addresses/' + a.id, { method: 'DELETE' });
          const wasDefault = a.is_default;
          this.addresses = this.addresses.filter((x) => x.id !== a.id);
          if (wasDefault && this.addresses.length) this.addresses = this.addresses.map((x, i) => (i === 0 ? { ...x, is_default: true } : x));
          if (this.addressId === a.id) this.addressId = null;
          this.toast('Address deleted.');
        } catch (e) { this.handleError(e); }
      },

      /** Re-read the account from the server, e.g. after the person clicked the link in their email. */
      async refreshMe() {
        try {
          const { data } = await this.request('/auth/me');
          this.user = data;
          this.persist();
          return data;
        } catch (e) { this.handleError(e); return null; }
      },

      async checkVerified(silent = false) {
        if (!this.user) return;
        const me = await this.refreshMe();
        if (me && me.email_verified) {
          this.modal = null;
          this.toast('Email verified. You can place your order now.');
          if (this.isCustomer) await this.loadCart();
        }
      },

      startVerifyWatch() {
        this.stopVerifyWatch();
        this._verifyWatch = setInterval(() => { if (!document.hidden) this.checkVerified(true); }, 4000);
      },
      stopVerifyWatch() {
        if (this._verifyWatch) { clearInterval(this._verifyWatch); this._verifyWatch = null; }
      },

      // ---- password reset ----
      async submitForgot() {
        this.busy = true; this.formError = ''; this.formErrors = {};
        try {
          await this.request('/auth/forgot-password', { method: 'POST', auth: false, body: { email: this.form.email } });
          this.formDone = 'If that email has a Zwiggy account, a reset link is on its way. It works for 60 minutes.';
        } catch (e) {
          if (e.status === 422) this.formErrors = e.details; else this.formError = e.message;
        } finally { this.busy = false; }
      },

      async submitReset() {
        this.busy = true; this.formError = ''; this.formErrors = {};
        try {
          await this.request('/auth/reset-password', {
            method: 'POST', auth: false,
            body: { token: this.route.query.token, email: this.route.query.email || this.form.email, password: this.form.password, password_confirmation: this.form.password_confirmation },
          });
          this.toast('Password changed. Log in with the new one.');
          this.go('/login');
        } catch (e) {
          if (e.status === 422) { this.formErrors = e.details; this.formError = e.code === 'INVALID_RESET_TOKEN' ? e.message : ''; } else this.formError = e.message;
        } finally { this.busy = false; }
      },

      async resendVerification() {
        try {
          await this.request('/auth/email/resend', { method: 'POST' });
          this.toast('Verification email sent.');
        } catch (e) { this.handleError(e); }
      },

      // =========================================================
      // cart
      // =========================================================
      async loadCart() {
        if (!this.isCustomer) return;
        try {
          const query = this.coupon ? '?coupon_code=' + encodeURIComponent(this.coupon) : '';
          const { data } = await this.request('/cart' + query);
          this.cart = { ...data, items: list(data.items) };
          if (this.coupon && !data.pricing.coupon_code) this.coupon = '';
        } catch (e) {
          if (this.coupon && e.code && e.code.startsWith('COUPON_')) {
            this.coupon = '';
            this.couponError = e.message;
            await this.loadCart();
          } else if (e.code !== 'EMAIL_NOT_VERIFIED') {
            this.handleError(e);
          }
        }
      },

      async setQty(item, quantity) {
        if (!this.requireLogin('Log in to start your bill.')) return;
        try {
          const { data } = await this.request('/cart/items', { method: 'PUT', body: { menu_item_id: item.id || item.menu_item_id, quantity } });
          this.cart = { ...data, items: list(data.items) };
          if (this.coupon) await this.loadCart();
        } catch (e) {
          if (e.code === 'CART_RESTAURANT_CONFLICT') this.modal = { type: 'switch', item, quantity };
          else this.handleError(e);
        }
      },

      async confirmSwitch() {
        const { item, quantity } = this.modal;
        this.modal = null;
        try {
          await this.request('/cart', { method: 'DELETE' });
          this.cart = emptyCart();
          this.coupon = '';
          await this.setQty(item, quantity);
        } catch (e) { this.handleError(e); }
      },

      async applyCoupon() {
        const code = this.couponInput.trim().toUpperCase();
        this.couponError = '';
        if (!code) return;
        this.coupon = code;
        await this.loadCart();
        if (this.coupon) { this.toast('Coupon ' + this.coupon + ' applied.'); this.couponInput = ''; }
      },

      removeCoupon() { this.coupon = ''; this.couponError = ''; this.loadCart(); },

      openSheet() { if (this.requireLogin('Log in to see your bill.')) this.sheetOpen = true; },
      closeOverlays() { this.sheetOpen = false; if (this.modal && this.modal.type !== 'placing') this.modal = null; },

      // =========================================================
      // checkout
      // =========================================================
      async openCheckout() {
        if (!this.requireLogin('Log in to check out.')) return;
        this.checkoutError = '';
        this.loading.checkout = true;
        try {
          await this.loadCart();
          const { data } = await this.request('/addresses');
          this.addresses = list(data);
          const preferred = this.addresses.find((a) => a.is_default) || this.addresses[0];
          if (!this.addressId || !this.addresses.some((a) => a.id === this.addressId)) this.addressId = preferred ? preferred.id : null;
          this.showAddressForm = this.addresses.length === 0;
        } catch (e) {
          this.handleError(e);
        } finally {
          this.loading.checkout = false;
        }
      },

      pinAddress() {
        if (!navigator.geolocation) { this.toast('This browser can\u2019t share a location.', true); return; }
        navigator.geolocation.getCurrentPosition((pos) => {
          this.addressForm.latitude = +pos.coords.latitude.toFixed(6);
          this.addressForm.longitude = +pos.coords.longitude.toFixed(6);
          this.toast('Location pinned to this address.');
        }, () => this.toast('Allow location access to pin this address.', true), { timeout: 10000 });
      },

      async saveAddress() {
        this.addressErrors = {};
        try {
          const body = { ...this.addressForm };
          if (!body.line2) delete body.line2;
          if (body.latitude === null || body.longitude === null) { delete body.latitude; delete body.longitude; }
          const { data } = await this.request('/addresses', { method: 'POST', body });
          this.addresses.push(data);
          this.addressId = data.id;
          this.showAddressForm = false;
          this.addressForm = { label: 'Home', line1: '', line2: '', city: '', pincode: '', phone: '', latitude: null, longitude: null };
          this.toast('Address saved.');
        } catch (e) {
          if (e.status === 422) this.addressErrors = e.details; else this.handleError(e);
        }
      },

      async placeOrder() {
        this.checkoutError = '';
        if (!this.cart.items.length) { this.checkoutError = 'Your bill is empty. Add a dish first.'; return; }
        if (!this.addressId) { this.checkoutError = 'Choose a delivery address.'; return; }
        this.placing = true;
        // The same key is reused if the request is retried, so a double click or a flaky network never creates two orders.
        if (!this.orderKey) this.orderKey = 'web-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
        try {
          const body = { address_id: this.addressId, payment_method: this.payMethod, eco_packaging: this.eco };
          if (this.coupon) body.coupon_code = this.coupon;
          const { data } = await this.request('/orders', { method: 'POST', body, headers: { 'Idempotency-Key': this.orderKey } });
          this.orderKey = null;
          this.cart = emptyCart();
          this.coupon = '';
          this.toast(data.payment_method === 'online' ? 'Order created. Pay to confirm it.' : 'Order placed.');
          this.go('/orders/' + data.id + (data.payment_method === 'online' ? '?pay=1' : ''));
        } catch (e) {
          if (e.status !== 0 && e.status !== 429 && e.status < 500) this.orderKey = null;
          this.checkoutError = e.message;
          if (e.code === 'EMAIL_NOT_VERIFIED') this.handleError(e);
          if (e.code === 'OUT_OF_STOCK' || e.code === 'ITEM_UNAVAILABLE') await this.loadCart();
        } finally {
          this.placing = false;
        }
      },

      // =========================================================
      // orders
      // =========================================================
      async openOrders() {
        if (!this.requireLogin('Log in to see your orders.')) return;
        this.loading.orders = true;
        try {
          const res = await this.request('/orders');
          this.orders = list(res);
        } catch (e) { this.handleError(e); } finally { this.loading.orders = false; }
      },

      async openOrder(id) {
        if (!this.requireLogin('Log in to see your order.')) return;
        this.order = null;
        this.tracking = null;
        this.trackInfo = null;
        this.payInfo = null;
        this.reviewRating = 0;
        this.reviewComment = '';
        this.reviewDone = false;
        this.reviewError = '';
        this.loading.order = true;
        try {
          await this.fetchOrder(id);
          this.loading.order = false;
          if (this.order.status === 'PENDING_PAYMENT' && this.order.payment_method === 'online') {
            await this.loadPayInfo();
            if (this.route.query.pay === '1' && this.payInfo && this.payInfo.checkout.provider === 'razorpay') this.payNow();
          }
          this.loadTracking();
          if (!this.isTerminal) this.startStream(id);
        } catch (e) {
          this.loading.order = false;
          this.handleError(e);
        }
      },

      async fetchOrder(id) {
        const { data } = await this.request('/orders/' + id);
        this.order = { ...data, items: list(data.items), history: list(data.history) };
        document.title = 'Order ' + data.reference + ' | Zwiggy';
      },

      async loadTracking() {
        try {
          const { data } = await this.request('/orders/' + this.order.id + '/tracking');
          this.tracking = data.courier_location ? { ...data.courier_location, at: data.courier_location.recorded_at } : null;
          this.trackInfo = data;
        } catch { /* tracking is optional */ }
        this.$nextTick(() => this.renderOrderMap());
      },

      /** What the map shows: the kitchen, the front door, and the courier once they start sharing. */
      get orderMapPoints() {
        if (!this.order || this.order.status === 'CANCELLED') return null;
        const t = this.trackInfo || {};
        const rest = t.restaurant || (this.order.restaurant && this.order.restaurant.latitude != null ? this.order.restaurant : null);
        const dest = t.destination || (this.order.delivery && this.order.delivery.latitude != null ? this.order.delivery : null);
        const courier = this.order.status === 'OUT_FOR_DELIVERY' ? (t.courier_location || null) : null;
        if (!rest && !dest && !courier) return null;
        return {
          rest: rest ? [rest.latitude, rest.longitude] : null,
          dest: dest ? [dest.latitude, dest.longitude] : null,
          courier: courier ? [courier.latitude, courier.longitude] : null,
        };
      },
      get courierAwayText() {
        const t = this.trackInfo;
        if (!t || t.courier_distance_km === null || t.courier_distance_km === undefined) return '';
        return t.courier_distance_km + ' km away, about ' + t.courier_minutes_away + ' min';
      },

      async renderOrderMap() {
        const el = document.getElementById('order-map');
        const pts = this.orderMapPoints;
        if (!el || !pts) return;
        try { await loadLeaflet(); } catch { return; }
        const L = window.L;
        let m = maps.order;
        if (m && m.getContainer() !== el) { m.remove(); m = null; maps.order = null; maps.orderPins = null; maps.orderRoute = null; maps.orderRouteKey = ''; maps.orderLeg = null; }
        const first = pts.courier || pts.dest || pts.rest;
        if (!m) {
          m = L.map(el, { scrollWheelZoom: false }).setView(first, 14);
          L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(m);
          maps.order = m; maps.orderPins = {}; maps.orderFitted = '';
        }
        const cuisine = this.order.restaurant ? this.order.restaurant.cuisine : '';
        const icons = {
          rest: () => L.divIcon({ className: 'pin pin--shop', html: '<img src="' + this.foodArt(cuisine, cuisine) + '" alt="">', iconSize: [46, 46], iconAnchor: [23, 23] }),
          dest: () => L.divIcon({ className: 'pin pin--home', html: PIN_SVG.home, iconSize: [42, 42], iconAnchor: [21, 21] }),
          courier: () => L.divIcon({ className: 'pin pin--bike', html: PIN_SVG.bike, iconSize: [46, 46], iconAnchor: [23, 23] }),
        };
        const titles = { rest: 'Restaurant', dest: 'Your address', courier: 'Your courier' };
        for (const k of ['rest', 'dest', 'courier']) {
          const at = pts[k];
          const pin = maps.orderPins[k];
          if (!at) { if (pin) { pin.remove(); delete maps.orderPins[k]; } continue; }
          if (pin) pin.setLatLng(at);
          else maps.orderPins[k] = L.marker(at, { icon: icons[k](), title: titles[k], keyboard: false }).addTo(m);
        }
        // The road route from the restaurant to the customer (public OSRM demo server), drawn once per pair of points.
        // If it cannot be fetched, a straight dashed line is drawn instead so the map still shows the direction.
        const routeKey = pts.rest && pts.dest ? pts.rest.join() + '|' + pts.dest.join() : '';
        if (maps.orderRouteKey !== routeKey) {
          maps.orderRouteKey = routeKey;
          if (maps.orderRoute) { maps.orderRoute.remove(); maps.orderRoute = null; }
          if (routeKey) {
            const straight = () => { if (maps.orderRouteKey === routeKey && !maps.orderRoute) maps.orderRoute = L.polyline([pts.rest, pts.dest], { color: '#3a6ecf', weight: 4, dashArray: '2 9', lineCap: 'round' }).addTo(m); };
            const url = 'https://router.project-osrm.org/route/v1/driving/' + pts.rest[1] + ',' + pts.rest[0] + ';' + pts.dest[1] + ',' + pts.dest[0] + '?overview=full&geometries=geojson';
            fetch(url).then((r) => (r.ok ? r.json() : Promise.reject(new Error('route')))).then((j) => {
              const line = j.routes && j.routes[0] && j.routes[0].geometry.coordinates.map((c) => [c[1], c[0]]);
              if (!line || maps.orderRouteKey !== routeKey) return straight();
              maps.orderRoute = L.polyline(line, { color: '#3a6ecf', weight: 6, opacity: 0.9, lineJoin: 'round' }).addTo(m);
              if (maps.orderRoute.bringToBack) maps.orderRoute.bringToBack();
            }).catch(straight);
          }
        }
        // From the courier to the door: a short dashed leg that follows them as they move.
        if (maps.orderLeg) { maps.orderLeg.remove(); maps.orderLeg = null; }
        if (pts.courier && pts.dest) maps.orderLeg = L.polyline([pts.courier, pts.dest], { color: '#14204a', weight: 3, dashArray: '6 8' }).addTo(m);

        // Re-fit only when the set of points changes, so the courier moving never snaps the view back.
        const sig = ['rest', 'dest', 'courier'].filter((k) => pts[k]).join();
        if (maps.orderFitted !== sig) {
          maps.orderFitted = sig;
          const all = ['rest', 'dest', 'courier'].map((k) => pts[k]).filter(Boolean);
          if (all.length > 1) m.fitBounds(all, { padding: [48, 48], maxZoom: 16 }); else m.setView(all[0], 15);
        }
        setTimeout(() => m.invalidateSize(), 60);
      },

      async loadPayInfo() {
        this.payLoading = true;
        try {
          const { data } = await this.request('/orders/' + this.order.id + '/payment', { method: 'POST' });
          this.payInfo = data;
        } catch (e) { this.payInfo = null; this.handleError(e); } finally { this.payLoading = false; }
      },

      /** Opens Razorpay's checkout window. The server confirms the signed result, then the order moves on by itself. */
      async payNow() {
        const { payment, checkout } = this.payInfo;
        try {
          await new Promise((resolve, reject) => {
            if (window.Razorpay) return resolve();
            const s = document.createElement('script');
            s.src = 'https://checkout.razorpay.com/v1/checkout.js';
            s.onload = resolve;
            s.onerror = () => reject(new ApiError(0, 'NETWORK', 'Couldn\u2019t load the payment window. Try again.'));
            document.head.appendChild(s);
          });
          const rzp = new window.Razorpay({
            key: checkout.key_id,
            amount: payment.amount_paise,
            currency: payment.currency || 'INR',
            order_id: payment.provider_order_id,
            name: 'Zwiggy',
            prefill: { name: this.user ? this.user.name : '', email: this.user ? this.user.email : '' },
            theme: { color: '#F29A1F' },
            modal: { ondismiss: () => { this.toast('Payment not completed. You can pay again from this page.'); } },
            handler: async (r) => {
              try {
                await this.request('/orders/' + this.order.id + '/payment/verify', {
                  method: 'POST',
                  body: {
                    provider_order_id: r.razorpay_order_id,
                    provider_payment_id: r.razorpay_payment_id,
                    signature: r.razorpay_signature,
                  },
                });
                await this.fetchOrder(this.order.id);
                this.payInfo = null;
                this.toast('Payment received. The restaurant has your order.');
              } catch (e) { this.handleError(e); }
            },
          });
          rzp.open();
        } catch (e) { this.handleError(e); }
      },

      askCancel() { this.modal = { type: 'cancel' }; },

      async confirmCancel() {
        this.modal = null;
        if (this.cancelling) return;
        this.cancelling = true;
        try {
          const { data } = await this.request('/orders/' + this.order.id + '/cancel', { method: 'POST', body: { reason: 'Cancelled by customer' } });
          this.order = { ...data, items: list(data.items), history: list(data.history) };
          this.payInfo = null;
          this.stopStream();
          this.toast('Order cancelled.');
        } catch (e) { this.handleError(e); } finally { this.cancelling = false; }
      },

      async openInvoice() {
        const win = window.open('', '_blank');
        try {
          const res = await this.request('/orders/' + this.order.id + '/invoice', { raw: true, headers: { Accept: 'text/html' } });
          if (!res.ok) throw new ApiError(res.status, 'INVOICE', 'The invoice isn\u2019t available yet.');
          const blob = await res.blob();
          if (win) win.location = URL.createObjectURL(blob);
        } catch (e) {
          if (win) win.close();
          this.handleError(e);
        }
      },

      async submitReview() {
        this.reviewError = '';
        if (!this.reviewRating) { this.reviewError = 'Choose a rating from 1 to 5.'; return; }
        try {
          await this.request('/orders/' + this.order.id + '/review', {
            method: 'POST', body: { rating: this.reviewRating, comment: this.reviewComment || null },
          });
          this.reviewDone = true;
          this.toast('Thanks for the review.');
        } catch (e) {
          if (e.status === 409 || e.status === 422) this.reviewError = e.message; else this.handleError(e);
        }
      },

      // ---- live updates by polling (cheap, works on any server, no connection is held open) ----
      poll(fn, ms) {
        this.stopStream();
        const token = { stop: false, t: null };
        this._poll = token;
        const tick = async () => {
          if (token.stop) return;
          try { if (!document.hidden) await fn(); } catch { /* try again on the next tick */ }
          if (!token.stop) token.t = setTimeout(tick, ms);
        };
        token.t = setTimeout(tick, ms);
      },

      startStream(orderId) {
        this.poll(async () => {
          const before = this.order && this.order.status;
          await this.fetchOrder(orderId);
          if (before && this.order.status !== before) {
            this.payInfo = null;
            this.toast('Your order is now: ' + this.statusLabel(this.order.status) + '.');
          }
          if (this.order.status === 'OUT_FOR_DELIVERY') await this.loadTracking(); else this.$nextTick(() => this.renderOrderMap());
          if (this.isTerminal) this.stopStream();
        }, 4000);
      },

      stopStream() {
        if (this._poll) { this._poll.stop = true; clearTimeout(this._poll.t); this._poll = null; }
      },

      // =========================================================
      // restaurant kitchen
      // =========================================================
      get kitchenGroups() {
        const by = (...st) => this.kitchen.orders.filter((o) => st.includes(o.status));
        return {
          new: by('PLACED'),
          cooking: by('ACCEPTED', 'PREPARING'),
          road: by('OUT_FOR_DELIVERY'),
          done: by('DELIVERED', 'CANCELLED'),
        };
      },

      async openKitchen() {
        if (!this.requireLogin('Log in to manage your restaurant.', 'restaurant')) return;
        if (!this.isOwner) { this.go(this.homePath); return; }
        await this.loadKitchen(true);
        this.poll(() => this.loadKitchen(false), 5000);
      },

      async loadKitchen(first) {
        if (first) this.kitchen.loading = true;
        try {
          const [rs, os] = await Promise.all([this.request('/owner/restaurants'), this.request('/owner/orders?per_page=50')]);
          this.kitchen.restaurants = list(rs);
          this.kitchen.orders = list(os);
          const newIds = this.kitchen.orders.filter((o) => o.status === 'PLACED').map((o) => o.id);
          if (this.kitchen.seen !== null && newIds.some((id) => !this.kitchen.seen.includes(id))) {
            this.toast('New order received.');
            this.beep();
          }
          this.kitchen.seen = newIds;
          if (first && !this.kitchen.menuRestaurantId && this.kitchen.restaurants.length) this.kitchen.menuRestaurantId = this.kitchen.restaurants[0].id;
        } catch (e) { if (first) this.handleError(e); } finally { this.kitchen.loading = false; }
      },

      beep() {
        try {
          const ctx = new (window.AudioContext || window.webkitAudioContext)();
          const osc = ctx.createOscillator(); const gain = ctx.createGain();
          osc.frequency.value = 880; gain.gain.value = 0.08;
          osc.connect(gain); gain.connect(ctx.destination); osc.start(); osc.stop(ctx.currentTime + 0.18);
        } catch { /* sound is optional */ }
      },

      /** One call for every kitchen/courier action: PATCH /orders/{id}/status. */
      async setStatus(order, status, note) {
        if (this.busyOrder) return;
        this.busyOrder = order.id;
        try {
          await this.request('/orders/' + order.id + '/status', { method: 'PATCH', body: { status, note: note || null } });
          if (this.route.name === 'kitchen') await this.loadKitchen(false); else await this.loadCourier(false);
        } catch (e) {
          this.handleError(e);
          if (this.route.name === 'kitchen') await this.loadKitchen(false); else await this.loadCourier(false);
        } finally { this.busyOrder = null; }
      },

      async toggleOpen(r) {
        try {
          const { data } = await this.request('/owner/restaurants/' + r.id, { method: 'PUT', body: { is_open: !r.is_open } });
          r.is_open = data.is_open;
          this.toast(data.is_open ? r.name + ' is open for orders.' : r.name + ' is closed. New orders are paused.');
        } catch (e) { this.handleError(e); }
      },

      async loadKitchenMenu() {
        const id = this.kitchen.menuRestaurantId;
        if (!id) return;
        try { this.kitchen.menu = list(await this.request('/owner/restaurants/' + id + '/menu-items')); } catch (e) { this.handleError(e); }
      },

      /** Shrinks big phone photos in the browser before upload. Small files pass through untouched. */
      async prepareImage(file, maxSide) {
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) throw new ApiError(0, 'IMAGE', 'Choose a JPG, PNG or WebP picture.');
        if (file.size < 1.2 * 1024 * 1024) return file;
        try {
          const bmp = await createImageBitmap(file);
          const scale = Math.min(1, maxSide / Math.max(bmp.width, bmp.height));
          const c = document.createElement('canvas');
          c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
          const ctx = c.getContext('2d');
          ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
          ctx.drawImage(bmp, 0, 0, c.width, c.height);
          const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.85));
          if (blob) return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
        } catch { /* fall back to the original */ }
        return file;
      },
      async sendImage(path, file, maxSide) {
        const fd = new FormData();
        fd.append('image', await this.prepareImage(file, maxSide));
        return this.request(path, { method: 'POST', body: fd });
      },

      pickDishPhoto(ev) {
        const file = ev.target.files && ev.target.files[0];
        if (!file) return;
        if (this.kitchen.dish.preview && this.kitchen.dish.preview.startsWith('blob:')) URL.revokeObjectURL(this.kitchen.dish.preview);
        this.kitchen.dish.file = file; this.kitchen.dish.removePhoto = false; this.kitchen.dish.preview = URL.createObjectURL(file);
      },
      dropDishPhoto() { this.kitchen.dish.file = null; this.kitchen.dish.preview = ''; this.kitchen.dish.removePhoto = true; },
      pickLogo(ev) {
        const file = ev.target.files && ev.target.files[0];
        if (!file) return;
        this.form.logoFile = file; this.form.logoPreview = URL.createObjectURL(file);
      },
      async uploadRestaurantImage(r, kind, ev) {
        const file = ev.target.files && ev.target.files[0];
        ev.target.value = '';
        if (!file) return;
        try {
          await this.sendImage('/owner/restaurants/' + r.id + '/images/' + kind, file, kind === 'logo' ? 500 : 1600);
          this.toast(kind === 'logo' ? 'Logo updated.' : 'Cover photo updated.');
          await this.loadKitchen(false);
        } catch (e) { this.handleError(e); }
      },
      async removeRestaurantImage(r, kind) {
        try {
          await this.request('/owner/restaurants/' + r.id + '/images/' + kind, { method: 'DELETE' });
          await this.loadKitchen(false);
        } catch (e) { this.handleError(e); }
      },
      async saveProfile(r) {
        try {
          await this.request('/owner/restaurants/' + r.id, { method: 'PUT', body: { description: r.description || null, address: r.address || null } });
          this.toast('Restaurant details saved.');
        } catch (e) { this.handleError(e); }
      },

      newDish() { this.kitchen.dish = { id: null, name: '', category: 'Main', price: '', stock: '', description: '', file: null, preview: '', removePhoto: false, image: null }; this.kitchen.dishErrors = {}; },
      editDish(d) {
        this.kitchen.dish = { id: d.id, name: d.name, category: d.category || 'Main', price: String(d.price_paise / 100), stock: d.stock === null || d.stock === undefined ? '' : String(d.stock), description: d.description || '', file: null, preview: d.image ? this.img(d.image) : '', removePhoto: false, image: d.image };
        this.kitchen.dishErrors = {};
      },
      async saveDish() {
        const d = this.kitchen.dish;
        const rupees = parseFloat(d.price);
        const body = {
          name: d.name, category: d.category || 'Main', description: d.description || null,
          price_paise: Number.isFinite(rupees) ? Math.round(rupees * 100) : null,
          stock: d.stock === '' || d.stock === null ? null : parseInt(d.stock, 10),
        };
        this.kitchen.dishBusy = true; this.kitchen.dishErrors = {};
        try {
          const saved = d.id
            ? await this.request('/owner/menu-items/' + d.id, { method: 'PUT', body })
            : await this.request('/owner/restaurants/' + this.kitchen.menuRestaurantId + '/menu-items', { method: 'POST', body });
          const dishId = (saved.data || saved).id;
          if (d.file) await this.sendImage('/owner/menu-items/' + dishId + '/image', d.file, 1200);
          else if (d.removePhoto && d.image) await this.request('/owner/menu-items/' + dishId + '/image', { method: 'DELETE' });
          this.toast(d.id ? 'Dish updated.' : 'Dish added to your menu.');
          this.kitchen.dish = null;
          await this.loadKitchenMenu();
        } catch (e) {
          if (e.status === 422) this.kitchen.dishErrors = e.details; else this.handleError(e);
        } finally { this.kitchen.dishBusy = false; }
      },
      async deleteDish(d) {
        if (!window.confirm('Remove ' + d.name + ' from your menu?')) return;
        try {
          await this.request('/owner/menu-items/' + d.id, { method: 'DELETE' });
          this.toast(d.name + ' removed.');
          await this.loadKitchenMenu();
        } catch (e) { this.handleError(e); }
      },

      async toggleDish(item) {
        try {
          const { data } = await this.request('/owner/menu-items/' + item.id, { method: 'PUT', body: { is_available: !item.is_available } });
          item.is_available = data.is_available;
          this.toast(item.name + (data.is_available ? ' is back on the menu.' : ' is sold out.'));
        } catch (e) { this.handleError(e); }
      },

      // =========================================================
      // admin dashboard
      // =========================================================
      async openAdmin() {
        if (!this.requireLogin('Log in as an admin.', 'admin')) return;
        if (!this.isAdmin) { this.go(this.homePath); return; }
        await this.loadAdmin(true);
        this.poll(() => this.loadAdmin(false), 30000);
      },

      isoDay(d) { return d.toISOString().slice(0, 10); },

      async loadAdmin(first) {
        if (first) this.admin.loading = true;
        const to = new Date();
        const from = new Date(Date.now() - (this.admin.days - 1) * 86400000);
        const q = '?from=' + this.isoDay(from) + '&to=' + this.isoDay(to);
        try {
          const [s, d, t, ap] = await Promise.all([
            this.request('/admin/analytics/summary' + q),
            this.request('/admin/analytics/revenue-daily' + q),
            this.request('/admin/staff'),
            this.request('/admin/applications'),
          ]);
          this.admin.summary = s.data || s;
          this.admin.daily = list(d);
          const staff = t.data || t;
          this.admin.staff = { restaurants: list(staff.restaurants), couriers: list(staff.couriers) };
          const apps = ap.data || ap;
          this.admin.applications = { restaurants: list(apps.restaurants), couriers: list(apps.couriers) };
        } catch (e) { if (first) this.handleError(e); } finally { this.admin.loading = false; }
      },

      get pendingCount() { return this.admin.applications.restaurants.length + this.admin.applications.couriers.length; },

      async decideApplication(kind, id, approve) {
        if (this.admin.deciding) return;
        this.admin.deciding = kind + id;
        try {
          await this.request('/admin/applications/' + kind + '/' + id + '/' + (approve ? 'approve' : 'reject'), { method: 'POST' });
          this.toast(approve ? 'Approved. They can log in now.' : 'Application rejected.');
          await this.loadAdmin(false);
        } catch (e) { this.handleError(e); await this.loadAdmin(false); } finally { this.admin.deciding = null; }
      },

      setAdminDays(n) { this.admin.days = n; this.loadAdmin(true); },

      /** Height of a revenue bar as a percentage of the best day in the range. */
      barHeight(row) {
        const max = Math.max(1, ...this.admin.daily.map((r) => Number(r.revenue_paise) || 0));
        return Math.max(3, Math.round(((Number(row.revenue_paise) || 0) / max) * 100));
      },

      async downloadOrdersCsv() {
        try {
          const res = await this.request('/admin/export/orders.csv', { raw: true });
          if (!res.ok) throw new ApiError(res.status, 'EXPORT', 'Could not export orders. Try again.');
          const url = URL.createObjectURL(await res.blob());
          const a = document.createElement('a');
          a.href = url; a.download = 'zwiggy-orders.csv';
          document.body.appendChild(a); a.click(); a.remove();
          setTimeout(() => URL.revokeObjectURL(url), 2000);
        } catch (e) { this.handleError(e); }
      },

      // =========================================================
      // courier
      // =========================================================
      async openDeliveries() {
        if (!this.requireLogin('Log in to see deliveries.', 'delivery')) return;
        if (!this.isCourier) { this.go(this.homePath); return; }
        await this.loadCourier(true);
        this.poll(() => this.loadCourier(false), 5000);
      },

      async loadCourier(first) {
        if (first) this.courier.loading = true;
        try {
          const [a, m] = await Promise.all([this.request('/delivery/available'), this.request('/delivery/orders')]);
          this.courier.available = list(a);
          this.courier.mine = list(m);
        } catch (e) { if (first) this.handleError(e); } finally { this.courier.loading = false; }
      },

      get carrying() { return this.courier.mine.filter((o) => o.status === 'OUT_FOR_DELIVERY'); },
      get dropped() { return this.courier.mine.filter((o) => o.status === 'DELIVERED'); },

      toggleSharing() {
        if (this.courier.sharing) { this.stopSharing(); this.toast('Location sharing is off.'); return; }
        if (!navigator.geolocation) { this.toast('This browser can\u2019t share a location.', true); return; }
        this.courier.sharing = true;
        const send = () => navigator.geolocation.getCurrentPosition((pos) => {
          this.carrying.forEach((o) => this.request('/delivery/orders/' + o.id + '/location', {
            method: 'POST', body: { latitude: pos.coords.latitude, longitude: pos.coords.longitude },
          }).catch(() => {}));
        }, () => { this.toast('Allow location access to share your position.', true); this.stopSharing(); });
        send();
        this._geo = setInterval(send, 15000);
        this.toast('Customers can now see where you are.');
      },

      /** Demo helper: drives the courier from the kitchen to the customer so the live map can be shown without moving. */
      simulateRide() {
        if (this.courier.simulating) { this.stopRide(); this.toast('Demo ride stopped.'); return; }
        const rides = this.carrying.filter((o) => o.restaurant && o.restaurant.latitude != null && o.delivery && o.delivery.latitude != null);
        if (!rides.length) { this.toast('Pick up an order that has a map location first.', true); return; }
        const steps = 24;
        let i = 0;
        this.courier.simulating = true;
        const tick = () => {
          i += 1;
          const t = i / steps;
          rides.forEach((o) => this.request('/delivery/orders/' + o.id + '/location', {
            method: 'POST',
            body: {
              latitude: o.restaurant.latitude + (o.delivery.latitude - o.restaurant.latitude) * t,
              longitude: o.restaurant.longitude + (o.delivery.longitude - o.restaurant.longitude) * t,
            },
          }).catch(() => {}));
          if (i >= steps) this.stopRide();
        };
        tick();
        this._ride = setInterval(tick, 2000);
        this.toast('Demo ride started. Open the order as the customer to watch.');
      },
      stopRide() {
        if (this._ride) { clearInterval(this._ride); this._ride = null; }
        this.courier.simulating = false;
      },

      stopSharing() {
        if (this._geo) { clearInterval(this._geo); this._geo = null; }
        this.courier.sharing = false;
      },

      // =========================================================
      // ui
      // =========================================================
      toast(message, bad = false) {
        const toast = { id: Date.now() + Math.random(), message, bad };
        this.toasts.push(toast);
        setTimeout(() => { this.toasts = this.toasts.filter((t) => t.id !== toast.id); }, 4500);
      },
    }));
  });
})();
