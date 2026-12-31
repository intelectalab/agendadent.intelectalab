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

// Odontograma: al tocar una superficie o el número de la pieza se abre el panel de hallazgos.
(function () {
    const carta = document.querySelector('.carta-dental.editable');
    const panel = document.querySelector('.panel-hallazgo');
    if (!carta || !panel) return;
    const form = panel.querySelector('form');
    const nombres = { vestibular: 'Vestibular', palatina_lingual: 'Palatina / lingual', mesial: 'Mesial', distal: 'Distal', oclusal_incisal: 'Oclusal / incisal' };
    const buscar = panel.querySelector('.buscar-hallazgo');
    let elegida = null;

    function filtrar() {
        const sup = form.superficie.value;
        const q = (buscar.value || '').toLowerCase().trim();
        panel.querySelectorAll('.opcion-hallazgo').forEach(o => {
            const encaja = (!q || o.dataset.nombre.includes(q)) && (sup || o.dataset.ambito === 'pieza');
            o.classList.toggle('oculta', !encaja);
            if (!encaja) o.querySelector('input').checked = false;
        });
    }

    function abrir(pieza, superficie, el) {
        form.pieza_fdi.value = pieza;
        form.superficie.value = superficie;
        panel.querySelector('[data-titulo-panel]').textContent = 'Pieza ' + pieza + (superficie ? ' · ' + nombres[superficie] : ' · toda la pieza');
        if (elegida) elegida.classList.remove('elegida');
        elegida = el.classList.contains('sup') ? el : null;
        if (elegida) elegida.classList.add('elegida');
        buscar.value = '';
        filtrar();
        document.body.classList.add('panel-abierto');
        panel.setAttribute('aria-hidden', 'false');
        setTimeout(() => buscar.focus(), 250);
    }

    function cerrar() {
        document.body.classList.remove('panel-abierto');
        panel.setAttribute('aria-hidden', 'true');
        if (elegida) elegida.classList.remove('elegida');
    }

    carta.addEventListener('click', e => {
        const el = e.target.closest('[data-pieza][data-superficie]');
        if (el) abrir(el.dataset.pieza, el.dataset.superficie, el);
    });
    buscar.addEventListener('input', filtrar);
    document.querySelectorAll('[data-cerrar-panel]').forEach(b => b.addEventListener('click', cerrar));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') cerrar(); });
})();

// Avisos creados desde JavaScript (mismo estilo que los del servidor).
function avisar(texto, error) {
    let caja = document.querySelector('.avisos');
    if (!caja) { caja = document.createElement('div'); caja.className = 'avisos'; caja.setAttribute('role', 'status'); document.body.appendChild(caja); }
    const a = document.createElement('div');
    a.className = 'aviso-flotante' + (error ? ' error' : '');
    a.innerHTML = '<span class="icono-ok">' + (error ? '!' : '✓') + '</span><span></span><button type="button" aria-label="Cerrar">×</button>';
    a.children[1].textContent = texto;
    const cerrar = () => { a.classList.add('saliendo'); setTimeout(() => a.remove(), 350); };
    a.querySelector('button').addEventListener('click', cerrar);
    caja.appendChild(a);
    setTimeout(cerrar, 6000);
}

// Agenda: arrastrar una cita a otra hora u otro sillón.
(function () {
    const cal = document.querySelector('.cal[data-px-min]');
    if (!cal) return;
    const pxMin = parseFloat(cal.dataset.pxMin), paso = parseInt(cal.dataset.paso, 10), inicio = parseInt(cal.dataset.inicio, 10), fin = parseInt(cal.dataset.fin, 10);
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const columnas = [...cal.querySelectorAll('.cal-col[data-sillon]')];
    let arrastre = null, recienArrastrada = false;

    const hora = (min) => { const t = inicio * 60 + min; return String(Math.floor(t / 60)).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0'); };

    cal.addEventListener('pointerdown', (e) => {
        const cita = e.target.closest('.cita.movible');
        if (!cita || e.button !== 0) return;
        const r = cita.getBoundingClientRect();
        arrastre = { cita, x0: e.clientX, y0: e.clientY, dy: e.clientY - r.top, activo: false, colOriginal: cita.parentElement, topOriginal: cita.style.top, dur: parseInt(cita.dataset.duracion, 10) };
    });

    window.addEventListener('pointermove', (e) => {
        if (!arrastre) return;
        if (!arrastre.activo) {
            if (Math.hypot(e.clientX - arrastre.x0, e.clientY - arrastre.y0) < 6) return;
            arrastre.activo = true;
            arrastre.cita.classList.add('arrastrando');
            cal.classList.add('moviendo');
            arrastre.etiqueta = document.createElement('div');
            arrastre.etiqueta.className = 'etiqueta-hora';
            arrastre.cita.appendChild(arrastre.etiqueta);
        }
        e.preventDefault();
        const col = columnas.find(c => { const r = c.getBoundingClientRect(); return e.clientX >= r.left && e.clientX <= r.right; }) || arrastre.cita.parentElement;
        if (col !== arrastre.cita.parentElement) col.appendChild(arrastre.cita);
        const r = col.getBoundingClientRect();
        let min = Math.round(((e.clientY - arrastre.dy) - r.top) / pxMin / paso) * paso;
        min = Math.max(0, Math.min(min, (fin - inicio) * 60 - arrastre.dur));
        arrastre.min = min; arrastre.col = col;
        arrastre.cita.style.top = (min * pxMin) + 'px';
        arrastre.etiqueta.textContent = hora(min) + ' – ' + hora(min + arrastre.dur);
        columnas.forEach(c => c.classList.toggle('destino', c === col));
    });

    window.addEventListener('pointerup', async () => {
        if (!arrastre) return;
        const a = arrastre; arrastre = null;
        if (!a.activo) return;
        recienArrastrada = true; setTimeout(() => recienArrastrada = false, 50);
        columnas.forEach(c => c.classList.remove('destino'));
        cal.classList.remove('moviendo');
        a.etiqueta?.remove();
        const volver = () => { a.colOriginal.appendChild(a.cita); a.cita.style.top = a.topOriginal; a.cita.classList.remove('arrastrando'); };
        if (a.col === a.colOriginal && a.cita.style.top === a.topOriginal) { volver(); return; }
        a.cita.classList.remove('arrastrando');
        a.cita.classList.add('guardando');
        try {
            const resp = await fetch(a.cita.dataset.mover, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ sillon: a.col.dataset.sillon, fecha: cal.dataset.fecha, hora: hora(a.min) }),
            });
            const datos = await resp.json().catch(() => ({}));
            if (!resp.ok) throw new Error(datos.mensaje || 'No se pudo mover la cita.');
            location.reload();
        } catch (err) {
            a.cita.classList.remove('guardando');
            volver();
            a.cita.classList.add('rebote');
            setTimeout(() => a.cita.classList.remove('rebote'), 500);
            avisar(err.message, true);
        }
    });

    cal.addEventListener('click', (e) => { if (recienArrastrada && e.target.closest('.cita')) e.preventDefault(); }, true);
    cal.addEventListener('dragstart', (e) => { if (e.target.closest('.cita')) e.preventDefault(); });
})();

// Buscador rápido: Ctrl+K (o Cmd+K) desde cualquier pantalla.
(function () {
    const caja = document.querySelector('.paleta');
    if (!caja) return;
    const entrada = caja.querySelector('input');
    const lista = caja.querySelector('.paleta-resultados');
    const icono = (n) => caja.querySelector(`template[data-icono="${n}"]`)?.innerHTML || '';
    let items = [], activo = 0, temporizador = null, ultima = null;

    function pintar(datos) {
        items = [];
        lista.innerHTML = '';
        const grupo = (titulo, filas) => {
            if (!filas.length) return;
            const h = document.createElement('div'); h.className = 'paleta-grupo'; h.textContent = titulo; lista.appendChild(h);
            filas.forEach((f) => {
                const a = document.createElement('a');
                a.href = f.url; a.className = 'paleta-item'; a.setAttribute('role', 'option');
                a.innerHTML = `<span class="ico">${icono(f.icono)}</span><span class="txt"><strong></strong><small></small></span><span class="ir">${icono('flecha')}</span>`;
                a.querySelector('strong').textContent = f.titulo;
                a.querySelector('small').textContent = f.detalle || '';
                a.style.setProperty('--i', items.length);
                a.addEventListener('mousemove', () => marcar(items.indexOf(a)));
                lista.appendChild(a); items.push(a);
            });
        };
        grupo('Pacientes', datos.pacientes || []);
        grupo(entrada.value ? 'Ir a' : 'Accesos rápidos', datos.acciones || []);
        if (!items.length) lista.innerHTML = '<div class="paleta-vacio">Sin resultados para «' + entrada.value.replace(/</g, '&lt;') + '».</div>';
        marcar(0);
    }

    function marcar(i) {
        if (!items.length) return;
        activo = (i + items.length) % items.length;
        items.forEach((el, j) => el.classList.toggle('activo', j === activo));
        items[activo].scrollIntoView({ block: 'nearest' });
    }

    async function buscar() {
        const q = entrada.value.trim();
        if (q === ultima) return;
        ultima = q;
        const r = await fetch(caja.dataset.url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
        if (r.ok && q === entrada.value.trim()) pintar(await r.json());
    }

    function abrir() {
        caja.hidden = false;
        requestAnimationFrame(() => caja.classList.add('abierto'));
        entrada.value = ''; ultima = null; buscar();
        setTimeout(() => entrada.focus(), 30);
    }
    function cerrar() {
        caja.classList.remove('abierto');
        setTimeout(() => { caja.hidden = true; }, 200);
    }

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); caja.hidden ? abrir() : cerrar(); return; }
        if (caja.hidden) return;
        if (e.key === 'Escape') cerrar();
        else if (e.key === 'ArrowDown') { e.preventDefault(); marcar(activo + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); marcar(activo - 1); }
        else if (e.key === 'Enter' && items[activo]) { e.preventDefault(); location.href = items[activo].href; }
    });
    entrada.addEventListener('input', () => { clearTimeout(temporizador); temporizador = setTimeout(buscar, 160); });
    document.querySelectorAll('[data-abrir-buscador]').forEach((b) => b.addEventListener('click', abrir));
    caja.querySelector('[data-cerrar-paleta]').addEventListener('click', cerrar);
})();

// Gastos: total en vivo y la casilla de caja solo con efectivo pagado.
(function () {
    const f = document.querySelector('form[data-gasto]');
    if (!f) return;
    const total = f.querySelector('[data-total-gasto]');
    const caja = f.querySelector('[data-desde-caja]');
    const moneda = total.textContent.split(' ')[0];
    const actualizar = () => {
        const t = (parseFloat(f.subtotal.value) || 0) + (parseFloat(f.igv.value) || 0);
        total.textContent = moneda + ' ' + t.toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const pagado = f.querySelector('input[type=checkbox][name=pagado]').checked;
        caja.style.display = pagado && f.forma_pago.value === 'efectivo' ? '' : 'none';
    };
    f.addEventListener('input', actualizar);
    f.addEventListener('change', actualizar);
    actualizar();
})();

// Dashboard: tooltip al pasar el mouse por cualquier marca con data-tip, y guía vertical en el gráfico de líneas.
(function () {
    const tip = document.querySelector('.tip-flotante');
    if (!tip) return;
    let activo = null;
    const mostrar = (el, e) => {
        tip.innerHTML = el.dataset.tip;
        tip.hidden = false;
        const r = tip.getBoundingClientRect();
        let x = e.clientX + 14, y = e.clientY + 14;
        if (x + r.width > innerWidth - 8) x = e.clientX - r.width - 14;
        if (y + r.height > innerHeight - 8) y = e.clientY - r.height - 14;
        tip.style.left = x + 'px'; tip.style.top = y + 'px';
        if (el.dataset.x) {
            const g = el.ownerSVGElement.querySelector('.guia');
            g.setAttribute('x1', el.dataset.x); g.setAttribute('x2', el.dataset.x); g.style.display = '';
        }
    };
    const ocultar = () => {
        tip.hidden = true;
        document.querySelectorAll('.guia').forEach(g => g.style.display = 'none');
        if (activo) activo.classList.remove('activa');
        activo = null;
    };
    document.addEventListener('pointermove', e => {
        const el = e.target.closest('[data-tip]');
        if (!el) return ocultar();
        if (activo !== el) { if (activo) activo.classList.remove('activa'); activo = el; el.classList.add('activa'); }
        mostrar(el, e);
    });
    document.addEventListener('scroll', ocultar, true);
})();

// Formularios que abren otra pestaña (WhatsApp): al volver, la lista se actualiza.
document.querySelectorAll('form[data-recargar]').forEach(f => f.addEventListener('submit', () => setTimeout(() => location.reload(), 800)));

// Pantalla de carga y barra de progreso al navegar.
(function () {
    const listo = () => document.documentElement.classList.add('cargado');
    if (document.readyState === 'complete') listo(); else window.addEventListener('load', listo);
    setTimeout(listo, 2500);   // nunca se queda tapando la pantalla
    window.addEventListener('pageshow', (e) => { if (e.persisted) { listo(); document.documentElement.classList.remove('navegando'); } });

    const navegar = () => document.documentElement.classList.add('navegando');
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || url.protocol.startsWith('mailto') || (url.pathname === location.pathname && url.search === location.search && url.hash)) return;
        navegar();
    });
    document.addEventListener('submit', (e) => { if (!e.defaultPrevented && !e.target.hasAttribute('data-sin-progreso')) setTimeout(() => { if (!e.defaultPrevented) navegar(); }, 0); });
})();

// Si el navegador muestra el login desde su memoria al ir "atrás", lo recarga para que la sesión abierta lleve al inicio.
window.addEventListener('pageshow', (e) => {
    if (e.persisted && document.querySelector('form[action$="/login"]')) location.reload();
});

// ===== Cerrar sesión con confirmación, pantalla al ingresar y bienvenida =====
(function () {
    const diente = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 3.5c-2.3 0-4 1.8-4 4.1 0 2 .8 3.3 1.5 4.9.7 1.7.9 3.5 1.3 5.5.3 1.5.9 3 2 3 1.3 0 1.6-2.2 2-3.9.3-1.2.9-1.9 1.7-1.9s1.4.7 1.7 1.9c.4 1.7.7 3.9 2 3.9 1.1 0 1.7-1.5 2-3 .4-2 .6-3.8 1.3-5.5.7-1.6 1.5-2.9 1.5-4.9 0-2.3-1.7-4.1-4-4.1-1.9 0-2.9 1-4.5 1s-2.6-1-4.5-1Z"/></svg>';

    // Confirmación al cerrar sesión
    document.querySelectorAll('form[data-confirmar-salida]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (form.dataset.confirmado) return;
            e.preventDefault();
            const v = document.createElement('div');
            v.className = 'modal-salida';
            v.innerHTML = '<div class="ms-caja" role="dialog" aria-modal="true" aria-labelledby="ms-t">'
                + '<div class="ms-icono"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg></div>'
                + '<h3 id="ms-t">¿Cerrar sesión?</h3><p>Para volver a entrar tendrás que escribir tu correo y contraseña.</p>'
                + '<div class="ms-botones"><button type="button" class="boton sec" data-no>Cancelar</button><button type="button" class="boton peligro-lleno" data-si>Sí, cerrar sesión</button></div></div>';
            document.body.appendChild(v);
            requestAnimationFrame(() => v.classList.add('abierto'));
            const cerrar = () => { v.classList.remove('abierto'); setTimeout(() => v.remove(), 250); document.removeEventListener('keydown', tecla); };
            const tecla = (ev) => { if (ev.key === 'Escape') cerrar(); };
            document.addEventListener('keydown', tecla);
            v.addEventListener('click', (ev) => { if (ev.target === v || ev.target.closest('[data-no]')) cerrar(); });
            v.querySelector('[data-si]').addEventListener('click', () => {
                v.querySelector('.ms-caja').innerHTML = '<div class="ms-saliendo"><span class="cp-orbita"><i></i><i></i><i></i></span><span class="cp-diente">' + diente + '</span></div><h3>Cerrando sesión…</h3><p>Hasta pronto.</p>';
                try { sessionStorage.removeItem('ad-bienvenida'); } catch (err) {}
                form.dataset.confirmado = '1';
                setTimeout(() => form.submit(), 700);
            });
            v.querySelector('[data-no]').focus();
        });
    });

    // Pantalla al ingresar
    const ingreso = document.querySelector('form[data-ingreso]');
    if (ingreso) {
        ingreso.addEventListener('submit', (ev) => {
            if (ingreso.dataset.enviando) return;
            const correo = ingreso.querySelector('[name=correo]'), clave = ingreso.querySelector('[name=clave]');
            if (!correo || !clave || !correo.value.trim() || !clave.value) return;
            try { sessionStorage.setItem('ad-bienvenida', '1'); } catch (err) {}
            const v = document.createElement('div');
            v.className = 'pantalla-ingreso';
            v.innerHTML = '<div class="pi-fondo"><i></i><i></i><i></i></div><div class="pi-centro"><span class="pi-pulso"></span><span class="pi-pulso b"></span><span class="pi-logo">' + diente + '</span></div>'
                + '<div class="pi-texto">Ingresando a tu clínica</div><div class="pi-pasos"><span>Verificando tu cuenta</span><span>Cargando tus permisos</span><span>Preparando tu agenda</span></div>';
            document.body.appendChild(v);
            requestAnimationFrame(() => v.classList.add('visible'));
            // Deja ver la animación un momento antes de enviar
            ev.preventDefault();
            ingreso.dataset.enviando = '1';
            setTimeout(() => ingreso.submit(), 1100);
        });
        // Si la clave estaba mal y se vuelve al login, no mostrar la bienvenida
        try { sessionStorage.removeItem('ad-bienvenida'); } catch (err) {}
    }

    // Bienvenida al entrar al sistema
    let flag = null; try { flag = sessionStorage.getItem('ad-bienvenida'); } catch (err) {}
    const nombre = document.body.dataset.usuario;
    if (flag && nombre) {
        try { sessionStorage.removeItem('ad-bienvenida'); } catch (err) {}
        let hora = new Date().getHours(); try { hora = Number(new Intl.DateTimeFormat('es-PE', { hour: 'numeric', hourCycle: 'h23', timeZone: 'America/Lima' }).format(new Date())); } catch (err) {}
        const saludo = hora < 12 ? 'Buenos días' : (hora < 19 ? 'Buenas tardes' : 'Buenas noches');
        const v = document.createElement('div');
        v.className = 'bienvenida-ingreso';
        v.innerHTML = '<div class="bi-centro"><span class="bi-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 10 17 19 7.5"/></svg></span><h2>' + saludo + ', <em></em></h2><p>Todo listo. Ya puedes empezar.</p></div>';
        v.querySelector('em').textContent = nombre;
        document.body.appendChild(v);
        setTimeout(() => v.classList.add('saliendo'), 1500);
        setTimeout(() => v.remove(), 2100);
    }
})();
