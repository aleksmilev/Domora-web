(() => {
  'use strict';

  const ACCEPTED = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];
  const MAX_BYTES = 15 * 1024 * 1024;
  const MSG_TYPE = 'Изберете JPG, PNG, WebP или AVIF изображение.';
  const MSG_SIZE = 'Максималният размер на файла е 15 MB.';
  const UPLOAD_ICON =
    '<svg class="admin-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m-5 5 5-5 5 5M4 16v4h16v-4"/></svg>';

  /**
   * @param {string} tag
   * @param {string} [cls]
   * @param {string} [text]
   * @returns {HTMLElement}
   */
  function el(tag, cls = '', text) {
    const node = document.createElement(tag);
    if (cls) {
      node.className = cls;
    }
    if (text !== undefined) {
      node.textContent = text;
    }
    return node;
  }

  /**
   * @param {HTMLCanvasElement} canvas
   * @param {string} type
   * @param {number} quality
   * @returns {Promise<Blob>}
   */
  function canvasToBlob(canvas, type, quality) {
    return new Promise((resolve, reject) => {
      canvas.toBlob(
        (blob) => {
          if (blob) {
            resolve(blob);
            return;
          }
          reject(new Error('Файлът не може да бъде прочетен като изображение.'));
        },
        type,
        quality
      );
    });
  }

  /**
   * @param {File} file
   * @returns {Promise<{width: number, height: number, draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void, close: () => void}>}
   */
  async function decodeSource(file) {
    if (typeof createImageBitmap === 'function') {
      try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        return {
          width: bitmap.width,
          height: bitmap.height,
          draw(ctx, w, h) {
            ctx.drawImage(bitmap, 0, 0, w, h);
          },
          close() {
            bitmap.close();
          },
        };
      } catch {
        // Fall through to Image decode.
      }
    }

    const url = URL.createObjectURL(file);
    const img = new Image();
    try {
      img.src = url;
      await img.decode();
      return {
        width: img.naturalWidth,
        height: img.naturalHeight,
        draw(ctx, w, h) {
          ctx.drawImage(img, 0, 0, w, h);
        },
        close() {
          URL.revokeObjectURL(url);
        },
      };
    } catch (err) {
      URL.revokeObjectURL(url);
      throw err;
    }
  }

  /**
   * @param {File} file
   * @returns {Promise<Blob>}
   */
  async function shrink(file) {
    if (!file || !ACCEPTED.includes(file.type)) {
      throw new Error(MSG_TYPE);
    }
    if (file.size > MAX_BYTES) {
      throw new Error(MSG_SIZE);
    }

    const source = await decodeSource(file);
    try {
      const factor = Math.min(1, 1400 / Math.max(source.width, source.height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(source.width * factor));
      canvas.height = Math.max(1, Math.round(source.height * factor));
      const ctx = canvas.getContext('2d');
      if (!ctx) {
        throw new Error('Файлът не може да бъде прочетен като изображение.');
      }
      source.draw(ctx, canvas.width, canvas.height);

      let blob = await canvasToBlob(canvas, 'image/webp', 0.82);
      while (blob.size > 480000 && canvas.width > 420) {
        const nextW = Math.max(1, Math.round(canvas.width * 0.8));
        const nextH = Math.max(1, Math.round(canvas.height * 0.8));
        const small = document.createElement('canvas');
        small.width = nextW;
        small.height = nextH;
        const sctx = small.getContext('2d');
        if (!sctx) {
          break;
        }
        sctx.drawImage(canvas, 0, 0, nextW, nextH);
        canvas.width = nextW;
        canvas.height = nextH;
        const cctx = canvas.getContext('2d');
        if (!cctx) {
          break;
        }
        cctx.drawImage(small, 0, 0);
        blob = await canvasToBlob(canvas, 'image/webp', 0.75);
      }
      return blob;
    } finally {
      source.close();
    }
  }

  /**
   * @param {File} file
   * @param {{cutout?: boolean}} [opts]
   * @returns {Promise<object>}
   */
  async function upload(file, opts = {}) {
    const cutout = !!opts.cutout;
    const blob = await shrink(file);
    const formData = new FormData();
    const name =
      blob.type === 'image/webp'
        ? 'image.webp'
        : blob.type === 'image/jpeg'
          ? 'image.jpg'
          : file.name || 'image.bin';
    formData.append('file', blob, name);
    if (cutout) {
      formData.append('cutout', '1');
    }
    if (!window.DomoraApi || typeof window.DomoraApi.upload !== 'function') {
      throw new Error('DomoraApi.upload липсва.');
    }
    return window.DomoraApi.upload('/api/admin/images', formData);
  }

  /**
   * @param {{label?: string, onImage?: (image: object) => void, cutout?: boolean|(() => boolean)}} [opts]
   * @returns {HTMLLabelElement}
   */
  function uploadControl(opts = {}) {
    const labelText = opts.label || 'Изберете или плъзнете изображение';
    const onImage = opts.onImage;

    const label = el('label', 'admin-upload');
    const file = el('input');
    file.type = 'file';
    file.accept = 'image/jpeg,image/png,image/webp,image/avif';
    file.setAttribute('aria-label', 'Избери изображение');

    const iconWrap = el('span');
    iconWrap.innerHTML = UPLOAD_ICON;
    const status = el('span', 'admin-status', 'JPG, PNG, WebP, AVIF · до 15 MB');

    label.append(
      iconWrap.firstElementChild || iconWrap,
      el('strong', '', labelText),
      file,
      el('span', 'admin-upload-action', 'Избери файл'),
      status
    );

    function cutoutFlag() {
      return typeof opts.cutout === 'function' ? !!opts.cutout() : !!opts.cutout;
    }

    /**
     * @param {File|undefined|null} f
     */
    async function handle(f) {
      if (!f) {
        return;
      }
      status.textContent = 'Обработване на изображението…';
      status.removeAttribute('role');
      file.disabled = true;
      try {
        const image = await upload(f, { cutout: cutoutFlag() });
        onImage?.(image);
        status.textContent = f.name;
      } catch (err) {
        const message = err && err.message ? String(err.message) : 'Неуспешно качване.';
        status.textContent = message;
        status.setAttribute('role', 'alert');
      } finally {
        file.disabled = false;
        file.value = '';
      }
    }

    file.addEventListener('change', () => {
      handle(file.files && file.files[0]);
    });
    label.addEventListener('dragover', (e) => {
      e.preventDefault();
      label.classList.add('drag');
    });
    label.addEventListener('dragleave', () => {
      label.classList.remove('drag');
    });
    label.addEventListener('drop', (e) => {
      e.preventDefault();
      label.classList.remove('drag');
      const dropped = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      handle(dropped);
    });

    return label;
  }

  /**
   * @param {{image?: object|null, alt?: string, isCutout?: boolean}} initial
   * @param {(state: {image: object|null, alt: string, isCutout: boolean}) => void} [onChange]
   * @returns {{wrap: HTMLElement, get: () => {imageId: number|null, alt: string, isCutout: boolean}}}
   */
  function imagePicker(initial, onChange) {
    let image = initial && initial.image ? initial.image : null;
    let alt = (initial && initial.alt) || '';
    let isCutout = !!(initial && initial.isCutout);

    const wrap = el('div', 'admin-image-picker');
    const preview = el('img', 'admin-image-preview');
    preview.alt = alt || 'Преглед';
    preview.src = imageUrl(image);

    const altInput = el('input');
    altInput.type = 'text';
    altInput.value = alt;
    altInput.addEventListener('input', () => {
      alt = altInput.value;
      preview.alt = alt || 'Преглед';
      notify();
    });

    const altField = el('label', 'admin-field');
    altInput.setAttribute('aria-label', 'Алтернативен текст');
    altField.append(
      el('span', '', 'Алтернативен текст'),
      altInput,
      el('small', '', 'Кратко описание за потребители на екранен четец.')
    );

    const cutoutLabel = el('label', 'admin-check');
    const cutoutInput = el('input');
    cutoutInput.type = 'checkbox';
    cutoutInput.checked = isCutout;
    cutoutLabel.append(cutoutInput, document.createTextNode('Снимка на бял фон (без рамка)'));
    const cutoutStatus = el('small', 'admin-image-status');
    cutoutInput.addEventListener('change', async () => {
      const wanted = cutoutInput.checked;
      isCutout = wanted;
      cutoutStatus.textContent = '';
      cutoutStatus.removeAttribute('role');
      if (image && typeof image.id === 'number') {
        // The image is already stored, so the flag is saved on the image itself right away.
        cutoutInput.disabled = true;
        try {
          const updated = await window.DomoraApi.post('/api/admin/images/' + image.id + '/cutout', {
            isCutout: wanted,
          });
          image = { ...image, ...updated };
          isCutout = !!image.isCutout;
          preview.src = imageUrl(image);
        } catch (err) {
          isCutout = !wanted;
          cutoutInput.checked = isCutout;
          cutoutStatus.textContent =
            err && err.message ? String(err.message) : 'Неуспешно записване на настройката.';
          cutoutStatus.setAttribute('role', 'alert');
        } finally {
          cutoutInput.disabled = false;
        }
      }
      notify();
    });

    const tools = el('div', 'admin-image-tools');
    tools.append(
      uploadControl({
        cutout: () => isCutout,
        onImage(next) {
          image = next;
          isCutout = !!(next && next.isCutout);
          cutoutInput.checked = isCutout;
          preview.src = imageUrl(image);
          notify();
        },
      }),
      altField,
      cutoutLabel,
      cutoutStatus
    );

    wrap.append(preview, tools);

    function notify() {
      onChange?.({ image, alt, isCutout });
    }

    return {
      wrap,
      get() {
        return {
          imageId: image && typeof image.id === 'number' ? image.id : null,
          alt,
          isCutout,
        };
      },
    };
  }

  /**
   * @param {object|null|undefined} image
   * @returns {string}
   */
  function imageUrl(image) {
    if (!image || typeof image !== 'object') {
      return '';
    }
    if (typeof image.url === 'string' && image.url !== '') {
      return image.url;
    }
    if (typeof image.thumbUrl === 'string' && image.thumbUrl !== '') {
      return image.thumbUrl;
    }
    return '';
  }

  window.DomoraImages = {
    shrink,
    upload,
    uploadControl,
    imagePicker,
  };
})();
