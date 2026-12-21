(() => {
  "use strict";

  const MAX_PIXELS = 64000000;
  const MAX_SIDE = 2560;
  const TARGET_BYTES = 2621440;
  const HARD_BYTES = 5242880;
  const TYPES = new Set(["image/jpeg", "image/png", "image/webp"]);

  function dimensions(bytes, type) {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    if (type === "image/png" && bytes.length >= 24 && view.getUint32(0) === 0x89504e47) {
      return [view.getUint32(16), view.getUint32(20)];
    }
    if (type === "image/jpeg" && bytes.length >= 4 && view.getUint16(0) === 0xffd8) {
      let offset = 2;
      while (offset + 9 < bytes.length) {
        if (bytes[offset] !== 0xff) break;
        const marker = bytes[offset + 1];
        if ([0xc0, 0xc1, 0xc2, 0xc3, 0xc5, 0xc6, 0xc7, 0xc9, 0xca, 0xcb, 0xcd, 0xce, 0xcf].includes(marker)) {
          return [view.getUint16(offset + 7), view.getUint16(offset + 5)];
        }
        if (marker === 0xd8 || marker === 0xd9) { offset += 2; continue; }
        const length = view.getUint16(offset + 2);
        if (length < 2) break;
        offset += 2 + length;
      }
    }
    if (type === "image/webp" && bytes.length >= 30 && String.fromCharCode(...bytes.slice(0, 4)) === "RIFF" && String.fromCharCode(...bytes.slice(8, 12)) === "WEBP") {
      const chunk = String.fromCharCode(...bytes.slice(12, 16));
      if (chunk === "VP8X") return [1 + (bytes[24] | bytes[25] << 8 | bytes[26] << 16), 1 + (bytes[27] | bytes[28] << 8 | bytes[29] << 16)];
      if (chunk === "VP8 " && bytes.length >= 30) return [view.getUint16(26, true) & 0x3fff, view.getUint16(28, true) & 0x3fff];
      if (chunk === "VP8L" && bytes.length >= 25) {
        const bits = view.getUint32(21, true);
        return [(bits & 0x3fff) + 1, ((bits >> 14) & 0x3fff) + 1];
      }
    }
    return null;
  }

  function tiffOrientation(bytes, start, length) {
    try {
      if (length < 8) return 1;
      const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength), end = start + length;
      const little = bytes[start] === 0x49 && bytes[start + 1] === 0x49;
      if ((!little && !(bytes[start] === 0x4d && bytes[start + 1] === 0x4d)) || view.getUint16(start + 2, little) !== 42) return 1;
      const ifdOffset = view.getUint32(start + 4, little);
      if (ifdOffset < 8 || ifdOffset > length - 2) return 1;
      const ifd = start + ifdOffset;
      const count = view.getUint16(ifd, little);
      if (count > Math.floor((end - ifd - 2) / 12)) return 1;
      for (let i = 0; i < count; i++) {
        const entry = ifd + 2 + i * 12;
        if (entry + 12 > end) return 1;
        if (view.getUint16(entry, little) !== 0x0112) continue;
        if (view.getUint16(entry + 2, little) !== 3 || view.getUint32(entry + 4, little) !== 1) return 1;
        const value = view.getUint16(entry + 8, little);
        return value >= 1 && value <= 8 ? value : 1;
      }
    } catch {}
    return 1;
  }

  function orientation(bytes, type) {
    try {
      if (type === "image/png") {
        let offset = 8;
        while (offset + 12 <= bytes.length) { const size = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength).getUint32(offset); if (size > bytes.length - offset - 12) return 1; const name = String.fromCharCode(...bytes.slice(offset + 4, offset + 8)); if (name === "eXIf") return tiffOrientation(bytes, offset + 8, size); offset += 12 + size; }
        return 1;
      }
      if (type === "image/webp") {
        let offset = 12;
        while (offset + 8 <= bytes.length) { const size = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength).getUint32(offset + 4, true); if (size > bytes.length - offset - 8) return 1; const name = String.fromCharCode(...bytes.slice(offset, offset + 4)); if (name === "EXIF") { const start = offset + 8, prefix = String.fromCharCode(...bytes.slice(start, start + 6)) === "Exif\0\0" ? 6 : 0; return tiffOrientation(bytes, start + prefix, size - prefix); } offset += 8 + size + (size & 1); }
        return 1;
      }
      if (bytes.length < 12 || bytes[0] !== 0xff || bytes[1] !== 0xd8) return 1;
      for (let offset = 2; offset + 4 < bytes.length;) {
      if (bytes[offset] !== 0xff) break;
      const marker = bytes[offset + 1], length = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength).getUint16(offset + 2);
      if (length > bytes.length - offset - 2) return 1;
      if (marker === 0xe1 && length > 10 && String.fromCharCode(...bytes.slice(offset + 4, offset + 10)) === "Exif\0\0") {
        return tiffOrientation(bytes, offset + 10, length - 8);
      }
      if (length < 2) break;
      offset += 2 + length;
      }
      return 1;
    } catch { return 1; }
  }

  async function digest(blob) {
    if (!crypto?.subtle) throw new Error("Проверка фотографии недоступна в этом браузере");
    const hash = new Uint8Array(await crypto.subtle.digest("SHA-256", await blob.arrayBuffer()));
    return Array.from(hash, (byte) => byte.toString(16).padStart(2, "0")).join("");
  }

  function canvasBlob(canvas, type, quality) {
    return new Promise((resolve, reject) => canvas.toBlob(
      (blob) => blob ? resolve(blob) : reject(new Error("Не удалось подготовить фотографию")), type, quality,
    ));
  }

  async function decode(file, rawWidth, rawHeight, exifOrientation) {
    if (globalThis.createImageBitmap) {
      try {
        const rotated = [5, 6, 7, 8].includes(exifOrientation);
        const width = rotated ? rawHeight : rawWidth, height = rotated ? rawWidth : rawHeight;
        const scale = Math.min(1, MAX_SIDE / Math.max(width, height));
        return await createImageBitmap(file, {
          imageOrientation: "from-image",
          resizeWidth: Math.max(1, Math.round(width * scale)),
          resizeHeight: Math.max(1, Math.round(height * scale)),
          resizeQuality: "high",
        });
      }
      catch (error) { throw new Error("Не удалось открыть фотографию. Выберите другой файл."); }
    }
    throw new Error("Не удалось открыть фотографию. Обновите браузер и повторите попытку.");
  }

  async function preparePhotoNow(file) {
    if (!(file instanceof Blob) || !TYPES.has(file.type)) throw new Error("Этот формат не поддерживается. Выберите JPEG, PNG или WebP");
    if (!file.size || file.size > 40 * 1024 * 1024) throw new Error("Файл фотографии слишком большой");
    const head = new Uint8Array(await file.slice(0, Math.min(file.size, 1048576)).arrayBuffer());
    const headerDimensions = dimensions(head, file.type);
    if (!headerDimensions) throw new Error("Не удалось проверить размеры фотографии; файл повреждён или не поддерживается");
    if (headerDimensions && (!headerDimensions[0] || !headerDimensions[1] || headerDimensions[0] * headerDimensions[1] > MAX_PIXELS)) {
      throw new Error("Разрешение фотографии слишком большое");
    }
    const encoded = new Uint8Array(await file.arrayBuffer());
    const exifOrientation = orientation(encoded, file.type);
    const source = await decode(file, headerDimensions[0], headerDimensions[1], exifOrientation);
    let canvas = null;
    try {
      const width = source.width || source.naturalWidth;
      const height = source.height || source.naturalHeight;
      if (!width || !height || width * height > MAX_PIXELS) throw new Error("Разрешение фотографии слишком большое");
      if (file.size <= TARGET_BYTES && ["image/png", "image/webp"].includes(file.type) && Math.max(headerDimensions[0], headerDimensions[1]) <= MAX_SIDE) {
        return { blob: file, name: file.name || "photo", mime: file.type, size: file.size, sha256: await digest(file) };
      }
      const scale = Math.min(1, MAX_SIDE / Math.max(width, height));
      const outputWidth = Math.max(1, Math.round(width * scale));
      const outputHeight = Math.max(1, Math.round(height * scale));
      canvas = document.createElement("canvas");
      canvas.width = outputWidth; canvas.height = outputHeight;
      const context = canvas.getContext("2d", { alpha: false });
      if (!context) throw new Error("Не удалось подготовить фотографию");
      context.drawImage(source, 0, 0, outputWidth, outputHeight);
      let quality = 0.88;
      let blob = await canvasBlob(canvas, "image/jpeg", quality);
      while (blob.size > TARGET_BYTES && quality > 0.48) {
        quality -= 0.1;
        blob = await canvasBlob(canvas, "image/jpeg", quality);
      }
      if (blob.size > HARD_BYTES) throw new Error("Не удалось уменьшить фотографию до 5 МБ");
      const base = String(file.name || "photo").replace(/\.[^.]+$/, "");
      return { blob, name: `${base}.jpg`, mime: "image/jpeg", size: blob.size, sha256: await digest(blob) };
    } finally {
      if (typeof source.close === "function") source.close();
      canvas?.getContext("2d")?.clearRect(0, 0, canvas.width, canvas.height);
      if (canvas) { canvas.width = 1; canvas.height = 1; }
    }
  }

  let preparationTail = Promise.resolve();
  function preparePhoto(file) {
    const run = preparationTail.then(() => preparePhotoNow(file));
    preparationTail = run.catch(() => undefined);
    return run;
  }

  globalThis.FMonitorFieldPhoto = Object.freeze({ preparePhoto, dimensions, MAX_PIXELS, MAX_SIDE, TARGET_BYTES, HARD_BYTES });
})();
