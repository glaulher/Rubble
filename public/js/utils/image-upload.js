// public/js/utils/image-upload.js

export const IMAGE_MAX_PHOTOS = 10;
export const IMAGE_MAX_SIZE_KB = 500;
export const IMAGE_MAX_SIZE_BYTES = IMAGE_MAX_SIZE_KB * 1024;

export function isImageFile(f) {
  if (!f) return false;
  const ext = (f.name || '').split('.').pop()?.toLowerCase();
  const validExts = ['jpg', 'jpeg', 'png', 'webp'];
  const validMimes = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/pjpeg',
    'image/x-png',
    'image/jfif',
  ];
  return validExts.includes(ext) || (Boolean(f.type) && validMimes.includes(f.type));
}

export async function compressImageIfNeeded(file, maxKb = IMAGE_MAX_SIZE_KB) {
  if (file.size <= maxKb * 1024) {
    return file;
  }

  if (typeof FileReader === 'undefined' || typeof Image === 'undefined') {
    return file;
  }

  return new Promise((resolve) => {
    const reader = new FileReader();
    reader.onload = (e) => {
      const img = new Image();
      img.onload = () => {
        let width = img.width;
        let height = img.height;
        const maxDim = 1920;
        if (width > maxDim || height > maxDim) {
          if (width > height) {
            height = Math.round((height * maxDim) / width);
            width = maxDim;
          } else {
            width = Math.round((width * maxDim) / height);
            height = maxDim;
          }
        }

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
          resolve(file);
          return;
        }
        ctx.drawImage(img, 0, 0, width, height);

        canvas.toBlob(
          (blob) => {
            if (blob && blob.size < file.size) {
              const baseName = file.name.replace(/\.[^.]+$/, '');
              const newFile = new File([blob], `${baseName}.jpg`, { type: 'image/jpeg' });
              resolve(newFile);
            } else {
              resolve(file);
            }
          },
          'image/jpeg',
          0.82
        );
      };
      img.onerror = () => resolve(file);
      img.src = String(e.target?.result || '');
    };
    reader.onerror = () => resolve(file);
    reader.readAsDataURL(file);
  });
}
