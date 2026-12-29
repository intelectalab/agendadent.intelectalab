// AgendaDent: interacciones y animaciones ligeras, sin dependencias.
(function () {
    const reducido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Menú lateral en pantallas chicas.
    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-abrir-menu]')) document.body.classList.add('menu-abierto');
        if (e.target.closest('[data-cerrar-menu]')) document.body.classList.remove('menu-abierto');
    });

    // Avisos flotantes: se cierran solos.
    document.querySelectorAll('.aviso-flotante').forEach((aviso) => {
        const cerrar = () => { aviso.classList.add('saliendo'); setTimeout(() => aviso.remove(), 350); };
        aviso.querySelector('[data-cerrar-aviso]')?.addEventListener('click', cerrar);
        setTimeout(cerrar, 5000);
    });

    // Botón con indicador de carga al enviar, y sin doble envío.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (e.defaultPrevented || form.method.toLowerCase() === 'get') return;
        const boton = e.submitter || form.querySelector('button[type=submit]');
        if (boton && boton.classList.contains('boton')) {
            setTimeout(() => { boton.classList.add('cargando'); boton.disabled = true; }, 0);
        }
    });
    window.addEventListener('pageshow', () => document.querySelectorAll('.boton.cargando').forEach((b) => { b.classList.remove('cargando'); b.disabled = false; }));

    // Cifras que cuentan desde cero.
    if (!reducido) {
        document.querySelectorAll('.cifra strong').forEach((el) => {
            const texto = el.textContent.trim();
            const m = texto.match(/^(\D*?)([\d,]+(?:\.\d+)?)(\D*)$/);
            if (!m) return;
            const [, antes, numero, despues] = m;
            const final = parseFloat(numero.replace(/,/g, ''));
            if (!isFinite(final) || final === 0) return;
            const decimales = (numero.split('.')[1] || '').length;
            const inicio = performance.now(), duracion = 900;
            const paso = (t) => {
                const p = Math.min(1, (t - inicio) / duracion), suave = 1 - Math.pow(1 - p, 3);
                const valor = (final * suave).toLocaleString('en-US', { minimumFractionDigits: decimales, maximumFractionDigits: decimales });
                el.textContent = antes + valor + despues;
                if (p < 1) requestAnimationFrame(paso); else el.textContent = texto;
            };
            requestAnimationFrame(paso);
        });
    }

    // Línea de "ahora" en la agenda del día.
    const cal = document.querySelector('[data-agenda-hoy]');
    if (cal) {
        const ahora = new Date(new Date().toLocaleString('en-US', { timeZone: 'America/Lima' }));
        const ini = +cal.dataset.inicio, fin = +cal.dataset.fin, px = +cal.dataset.pxMin;
        const min = (ahora.getHours() - ini) * 60 + ahora.getMinutes();
        if (min >= 0 && min <= (fin - ini) * 60) {
            cal.querySelectorAll('.cal-col').forEach((col) => {
                const linea = document.createElement('div');
                linea.className = 'ahora'; linea.style.top = (min * px) + 'px';
                col.appendChild(linea);
            });
        }
    }
})();
