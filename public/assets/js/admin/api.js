(() => {
  'use strict';

  class ApiError extends Error {
    /**
     * @param {string} message
     * @param {{code?: string|null, field?: string|null, status?: number, data?: unknown}} [extra]
     */
    constructor(message, extra = {}) {
      super(message);
      this.name = 'ApiError';
      this.code = extra.code ?? null;
      this.field = extra.field ?? null;
      this.status = extra.status ?? 0;
      this.data = extra.data ?? null;
    }
  }

  function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? String(meta.getAttribute('content') || '') : '';
  }

  /**
   * @param {Response} response
   * @returns {Promise<any>}
   */
  async function parseBody(response) {
    const text = await response.text();
    if (!text) {
      return null;
    }
    try {
      return JSON.parse(text);
    } catch {
      return null;
    }
  }

  /**
   * @param {Response} response
   * @param {any} body
   * @returns {never}
   */
  function throwFromResponse(response, body) {
    const message =
      body && typeof body.error === 'string' && body.error !== ''
        ? body.error
        : 'Възникна грешка. Опитайте отново.';
    throw new ApiError(message, {
      code: body && typeof body.code === 'string' ? body.code : null,
      field: body && typeof body.field === 'string' ? body.field : null,
      status: response.status,
      data: body && body.data !== undefined ? body.data : null,
    });
  }

  /**
   * @param {string} path
   * @param {Record<string, string|number|boolean|null|undefined>} [params]
   * @returns {string}
   */
  function withQuery(path, params) {
    if (!params) {
      return path;
    }
    const qs = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
      if (value === undefined || value === null) {
        continue;
      }
      qs.set(key, String(value));
    }
    const encoded = qs.toString();
    if (!encoded) {
      return path;
    }
    return path + (path.includes('?') ? '&' : '?') + encoded;
  }

  /**
   * @param {string} path
   * @param {RequestInit} init
   * @returns {Promise<any>}
   */
  async function request(path, init) {
    let response;
    try {
      response = await fetch(path, {
        credentials: 'same-origin',
        ...init,
        headers: {
          'X-CSRF-Token': csrfToken(),
          ...(init.headers || {}),
        },
      });
    } catch {
      throw new ApiError('Връзката е прекъсната. Опитайте отново.');
    }

    const body = await parseBody(response);
    if (!response.ok || !body || body.ok !== true) {
      throwFromResponse(response, body);
    }
    return body.data;
  }

  /**
   * @param {string} path
   * @param {Record<string, string|number|boolean|null|undefined>} [params]
   * @returns {Promise<any>}
   */
  function get(path, params) {
    return request(withQuery(path, params), {
      method: 'GET',
    });
  }

  /**
   * @param {string} path
   * @param {unknown} body
   * @returns {Promise<any>}
   */
  function post(path, body) {
    return request(path, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(body ?? {}),
    });
  }

  /**
   * Multipart upload (no Content-Type header — browser sets the boundary).
   * @param {string} path
   * @param {FormData} formData
   * @returns {Promise<any>}
   */
  async function upload(path, formData) {
    return request(path, {
      method: 'POST',
      body: formData,
    });
  }

  window.DomoraApi = {
    ApiError,
    get,
    post,
    upload,
  };
})();
