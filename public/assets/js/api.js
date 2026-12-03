/**
 * SumutGO RESTful API v1 Client
 * Seluruh komunikasi data & autentikasi wajib melalui endpoint backend CodeIgniter 4 (/api/v1/...).
 */
(function (global) {
  'use strict';

  const TOKEN_KEY = 'sumutgo_jwt_token';
  const USER_KEY = 'sumutgo_user';

  function getBaseUrl() {
    const raw = (global.SUMUTGO_CONFIG && global.SUMUTGO_CONFIG.apiV1BaseUrl) || '/api/v1';
    return String(raw).replace(/\/+$/, '');
  }

  class ApiError extends Error {
    constructor(message, status = 500, errors = null, payload = null) {
      super(message);
      this.name = 'ApiError';
      this.status = status;
      this.errors = errors;
      this.payload = payload;
    }
  }

  function getToken() {
    try {
      return global.localStorage.getItem(TOKEN_KEY) || '';
    } catch (_) {
      return '';
    }
  }

  function setToken(token) {
    try {
      if (token) {
        global.localStorage.setItem(TOKEN_KEY, String(token));
      } else {
        global.localStorage.removeItem(TOKEN_KEY);
      }
    } catch (_) {
      // Ignore storage quota / privacy mode errors
    }
  }

  function getStoredUser() {
    try {
      const raw = global.localStorage.getItem(USER_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (_) {
      return null;
    }
  }

  function setStoredUser(user) {
    try {
      if (user) {
        global.localStorage.setItem(USER_KEY, JSON.stringify(user));
      } else {
        global.localStorage.removeItem(USER_KEY);
      }
    } catch (_) {
      // Ignore storage errors
    }
  }

  function clearSessionStorage() {
    setToken('');
    setStoredUser(null);
  }

  function buildQueryString(params) {
    if (!params || typeof params !== 'object') return '';
    const sp = new URLSearchParams();
    Object.entries(params).forEach(([key, val]) => {
      if (val !== undefined && val !== null && String(val).trim() !== '') {
        sp.set(key, String(val));
      }
    });
    const qs = sp.toString();
    return qs ? `?${qs}` : '';
  }

  async function request(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = Object.assign({ Accept: 'application/json' }, options.headers || {});

    if (!options.skipAuth) {
      const token = getToken();
      if (token) {
        headers.Authorization = `Bearer ${token}`;
      }
    }

    let body = options.body;
    if (body !== undefined && body !== null && !(body instanceof FormData) && typeof body !== 'string') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }

    const url = `${getBaseUrl()}${path.startsWith('/') ? path : `/${path}`}`;
    let response;
    try {
      response = await global.fetch(url, {
        method,
        headers,
        body,
        credentials: 'same-origin',
      });
    } catch (networkErr) {
      throw new ApiError('Tidak dapat terhubung ke server API SumutGO. Periksa koneksi Anda.', 0, null, networkErr);
    }

    let payload = null;
    const contentType = response.headers.get('content-type') || '';
    if (contentType.includes('application/json')) {
      try {
        payload = await response.json();
      } catch (_) {
        payload = null;
      }
    } else {
      const text = await response.text().catch(() => '');
      payload = text ? { message: text } : null;
    }

    if (!response.ok || (payload && payload.status === 'error')) {
      const msg = (payload && payload.message) || `Permintaan gagal (HTTP ${response.status}).`;
      const errors = (payload && payload.errors) || null;

      if (response.status === 401 && options.handleUnauthorized !== false) {
        global.dispatchEvent(new CustomEvent('sumutgo:unauthorized', {
          detail: { status: response.status, message: msg, path },
        }));
      }

      throw new ApiError(msg, response.status, errors, payload);
    }

    return payload || { status: 'success', message: 'OK', data: null };
  }

  const SumutGoApi = {
    ApiError,
    getToken,
    setToken,
    getStoredUser,
    setStoredUser,
    clearSessionStorage,
    request,

    auth: {
      register(payload) {
        return request('/auth/register', {
          method: 'POST',
          body: payload,
          skipAuth: true,
          handleUnauthorized: false,
        });
      },
      login(payload) {
        return request('/auth/login', {
          method: 'POST',
          body: payload,
          skipAuth: true,
          handleUnauthorized: false,
        });
      },
      me() {
        return request('/auth/me', {
          method: 'GET',
        });
      },
      logout() {
        return request('/auth/logout', {
          method: 'POST',
          handleUnauthorized: false,
        });
      },
    },

    guides: {
      list(params = {}) {
        return request(`/guides${buildQueryString(params)}`, { method: 'GET' });
      },
      detail(identifier) {
        return request(`/guides/${encodeURIComponent(identifier)}`, { method: 'GET' });
      },
    },

    master: {
      all() {
        return request('/master/all', { method: 'GET' });
      },
    },

    bookings: {
      list(params = {}) {
        return request(`/bookings${buildQueryString(params)}`, { method: 'GET' });
      },
      detail(id) {
        return request(`/bookings/${encodeURIComponent(id)}`, { method: 'GET' });
      },
      create(payload) {
        return request('/bookings', {
          method: 'POST',
          body: payload,
        });
      },
      updateStatus(id, payload) {
        return request(`/bookings/${encodeURIComponent(id)}/status`, {
          method: 'PATCH',
          body: payload,
        });
      },
    },

    reviews: {
      list(params = {}) {
        return request(`/reviews${buildQueryString(params)}`, { method: 'GET' });
      },
      create(payload) {
        return request('/reviews', {
          method: 'POST',
          body: payload,
        });
      },
    },

    bookingContacts: {
      list(params = {}) {
        return request(`/booking-contacts${buildQueryString(params)}`, { method: 'GET' });
      },
      create(payload) {
        return request('/booking-contacts', {
          method: 'POST',
          body: payload,
        });
      },
      confirm(id, payload) {
        return request(`/booking-contacts/${encodeURIComponent(id)}/confirm`, {
          method: 'PATCH',
          body: payload,
        });
      },
    },

    users: {
      list(params = {}) {
        return request(`/users${buildQueryString(params)}`, { method: 'GET' });
      },
      verify(id, payload) {
        return request(`/users/${encodeURIComponent(id)}/verify`, {
          method: 'PATCH',
          body: payload,
        });
      },
    },

    stats() {
      return request('/stats', { method: 'GET' });
    },

    transport: {
      status() {
        return request('/transport/status', { method: 'GET', handleUnauthorized: false });
      },
      transports() {
        return request('/transport/transports', { method: 'GET', handleUnauthorized: false });
      },
      lokasi(params = {}) {
        return request(`/transport/lokasi${buildQueryString(params)}`, { method: 'GET', handleUnauthorized: false });
      },
      tarif(params = {}) {
        return request(`/transport/tarif${buildQueryString(params)}`, { method: 'GET', handleUnauthorized: false });
      },
      rekomendasiWisata(payload = {}, method = 'POST') {
        const upper = String(method || 'POST').toUpperCase() === 'GET' ? 'GET' : 'POST';
        if (upper === 'GET') {
          return request(`/transport/rekomendasi-wisata${buildQueryString(payload)}`, {
            method: 'GET',
            handleUnauthorized: false,
          });
        }
        return request('/transport/rekomendasi-wisata', {
          method: 'POST',
          body: payload,
          handleUnauthorized: false,
        });
      },
      master(resource, params = {}) {
        return request(`/transport/master/${encodeURIComponent(resource)}${buildQueryString(params)}`, {
          method: 'GET',
          handleUnauthorized: false,
        });
      },
      admin: {
        list(resource, params = {}) {
          return request(`/transport/admin/${encodeURIComponent(resource)}${buildQueryString(params)}`, { method: 'GET' });
        },
        show(resource, id) {
          return request(`/transport/admin/${encodeURIComponent(resource)}/${encodeURIComponent(id)}`, { method: 'GET' });
        },
        create(resource, payload) {
          return request(`/transport/admin/${encodeURIComponent(resource)}`, {
            method: 'POST',
            body: payload,
          });
        },
        update(resource, id, payload) {
          return request(`/transport/admin/${encodeURIComponent(resource)}/${encodeURIComponent(id)}`, {
            method: 'PUT',
            body: payload,
          });
        },
        remove(resource, id) {
          return request(`/transport/admin/${encodeURIComponent(resource)}/${encodeURIComponent(id)}`, {
            method: 'DELETE',
          });
        },
      },
    },

    hotel: {
      hotels(params = {}) {
        return request(`/hotel/hotels${buildQueryString(params)}`, { method: 'GET', handleUnauthorized: false });
      },
      detail(id) {
        return request(`/hotel/hotels/${encodeURIComponent(id)}`, { method: 'GET', handleUnauthorized: false });
      },
      kecamatan() {
        return request('/hotel/kecamatan', { method: 'GET', handleUnauthorized: false });
      },
      reviews(hotelId) {
        return request(`/hotel/reviews${buildQueryString({ hotel_id: hotelId })}`, { method: 'GET', handleUnauthorized: false });
      },
    },

    kuliner: {
      restoran(params = {}) {
        return request(`/kuliner/restoran${buildQueryString(params)}`, { method: 'GET', handleUnauthorized: false });
      },
      detail(slug) {
        return request(`/kuliner/restoran/${encodeURIComponent(slug)}`, { method: 'GET', handleUnauthorized: false });
      },
      terdekat(params = {}) {
        return request(`/kuliner/terdekat${buildQueryString(params)}`, { method: 'GET', handleUnauthorized: false });
      },
      kategori() {
        return request('/kuliner/kategori', { method: 'GET', handleUnauthorized: false });
      },
      ulasan(restoranId) {
        return request(`/kuliner/ulasan${buildQueryString({ restoran_id: restoranId })}`, { method: 'GET', handleUnauthorized: false });
      },
    },
  };

  global.SumutGoApi = SumutGoApi;
})(window);
