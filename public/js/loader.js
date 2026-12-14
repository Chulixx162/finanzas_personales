document.addEventListener('DOMContentLoaded', () => {
  const loader = document.getElementById('global-loader');
  if (!loader) return;

  const textoLoader = loader.querySelector('.global-loader__texto');
  const NAV_DELAY_MS = 400;
  const SUBMIT_DELAY_MS = 300;
  let loaderTimer = null;

  const limpiarTimer = () => {
    if (loaderTimer !== null) {
      clearTimeout(loaderTimer);
      loaderTimer = null;
    }
  };

  window.mostrarLoader = (mensaje = 'Cargando datos...', delayMs = 0) => {
    limpiarTimer();
    const activar = () => {
      if (textoLoader) textoLoader.textContent = mensaje;
      loader.classList.add('activo');
    };

    if (delayMs > 0) {
      loaderTimer = window.setTimeout(activar, delayMs);
    } else {
      activar();
    }
  };

  window.ocultarLoader = () => {
    limpiarTimer();
    loader.classList.remove('activo');
  };

  const esDescarga = (enlace, href) => {
    if (enlace.hasAttribute('download')) return true;
    return /(?:[?&](?:exportar|descargar|formato)=|[?&]action=(?:export|download)|documentsController\.php)/i.test(href);
  };

  // 1. Mostrar al navegar entre páginas solo si tarda más de 400 ms
  document.addEventListener('click', (e) => {
    const enlace = e.target.closest('a[href]');
    if (!enlace || e.defaultPrevented) return;

    const href = enlace.getAttribute('href');
    if (
      !href ||
      href.startsWith('#') ||
      href.startsWith('javascript:') ||
      enlace.target === '_blank' ||
      e.ctrlKey ||
      e.metaKey ||
      e.shiftKey ||
      e.altKey ||
      e.button !== 0 ||
      esDescarga(enlace, href)
    ) {
      return;
    }

    window.mostrarLoader('Cargando...', NAV_DELAY_MS);
  });

  // 2. Mostrar al enviar formularios solo si tarda más de 300 ms (respetando SweetAlert2 y descargas/_blank)
  document.addEventListener('submit', (e) => {
    if (e.defaultPrevented) return;
    if (typeof Swal !== 'undefined' && Swal.isVisible()) return;

    const form = e.target;
    if (form.target === '_blank') return;

    const submitter = e.submitter || null;
    const submitterVal = submitter && typeof submitter.value === 'string' ? submitter.value : '';
    if (/export|download/i.test(submitterVal)) return;

    const btn = submitter || form.querySelector('button[type="submit"], input[type="submit"]');
    if (btn) {
      btn.disabled = true;
      if (btn.tagName === 'BUTTON') {
        btn.textContent = 'Cargando...';
      } else {
        btn.value = 'Cargando...';
      }
    }

    window.mostrarLoader('Procesando datos...', SUBMIT_DELAY_MS);
  });
});

// 3. Ocultar y cancelar temporizadores al terminar o cambiar de página
window.addEventListener('load', () => {
  if (window.ocultarLoader) window.ocultarLoader();
});

window.addEventListener('pageshow', () => {
  if (window.ocultarLoader) window.ocultarLoader();
});

window.addEventListener('pagehide', () => {
  if (window.ocultarLoader) window.ocultarLoader();
});
