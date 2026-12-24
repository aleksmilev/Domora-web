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
   * Multipart upload (no Content-Type header — browser sets the boundary).
   * @param {string} path
   * @param {FormData} formData
   * @returns {Promise<any>}
   */
  async function upload(path, formData) {
    let response;
    try {
      response = await fetch(path, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'X-CSRF-Token': csrfToken(),
        },
        body: formData,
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

  window.DomoraApi = {
    ApiError,
    upload,
  };
})();
