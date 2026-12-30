<?php // App instalable (PWA): manifiesto, iconos y registro del service worker (página «Sin conexión» y notificaciones push). ?>
  <link rel="manifest" href="<?= url('manifest.webmanifest') ?>">
  <meta name="theme-color" content="#14291B">
  <link rel="icon" type="image/png" sizes="192x192" href="<?= url('assets/img/icono-192.png') ?>">
  <link rel="apple-touch-icon" href="<?= url('assets/img/apple-touch-icon.png') ?>">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="Traza FI">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <script>if ('serviceWorker' in navigator) { window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {})); }
  (() => {
    const enApp = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const guia = location.pathname.startsWith('/notificaciones/app');
    const visto = (k) => { try { return !!localStorage.getItem(k); } catch (e) { return true; } };
    const conSesion = () => !!document.body && Number(document.body.dataset.user) > 0;
    // Franja discreta al pie, con una acción y un botón para cerrarla; cerrada, no vuelve a salir en ese dispositivo.
    const franja = (texto, accion, clave) => {
      const d = document.createElement('div');
      d.setAttribute('role', 'status');
      d.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;z-index:9999;background:#1f4d36;color:#fff;border-radius:12px;padding:12px 14px;display:flex;gap:10px;align-items:center;box-shadow:0 6px 20px rgba(0,0,0,.25);font-size:14px';
      const t = document.createElement('span'); t.style.flex = '1'; t.textContent = texto;
      accion.style.cssText = 'background:#fff;color:#1f4d36;border:0;border-radius:8px;padding:8px 12px;font:inherit;font-weight:700;text-decoration:none;cursor:pointer;white-space:nowrap';
      const x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', 'Cerrar'); x.textContent = '×';
      x.style.cssText = 'background:none;border:0;color:#fff;font-size:24px;cursor:pointer';
      x.onclick = () => { try { localStorage.setItem(clave, '1'); } catch (e) {} d.remove(); };
      d.append(t, accion, x); document.body.appendChild(d);
      // Con el menú lateral desplegado se oculta, para no tapar sus últimas opciones; al cerrarlo vuelve.
      const menu = document.getElementById('menu-lateral');
      if (menu) {
        const ajustar = () => { d.style.display = menu.classList.contains('abierto') ? 'none' : 'flex'; };
        new MutationObserver(ajustar).observe(menu, { attributes: true, attributeFilter: ['class'] });
        ajustar();
      }
      return d;
    };
    // Franja «Instalar Traza FI»: solo en el inicio, en el celular, con sesión y sin tenerla instalada.
    const celular = /android|iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const ios = celular && !/android/i.test(navigator.userAgent);
    const ofrecer = () => celular && conSesion() && document.body.classList.contains('portal-minimal') && !enApp() && !visto('trazaAvisoInstalar');
    const invitacion = '📲 Instala Traza FI en tu teléfono: se abre desde su icono y te avisa al momento.';
    let barra = null;
    // Aviso de instalación del navegador (Chrome/Edge): en la guía lo usa su botón «Instalar Traza FI»; en el inicio, la franja.
    window.addEventListener('beforeinstallprompt', (e) => {
      if (guia) { e.preventDefault(); window.__trazaInstalar = e; document.dispatchEvent(new Event('traza-instalable')); return; }
      if (barra || !ofrecer()) return;
      e.preventDefault();
      const b = document.createElement('button'); b.type = 'button'; b.textContent = 'Instalar';
      b.onclick = async () => { try { e.prompt(); await e.userChoice; } catch (x) {} if (barra) barra.remove(); };
      barra = franja(invitacion, b, 'trazaAvisoInstalar');
    });
    window.addEventListener('appinstalled', () => { if (barra) barra.remove(); });
    window.addEventListener('load', () => {
      if (guia || !conSesion()) return;
      if (enApp()) {
        // En la app instalada, si aún no se han activado las notificaciones, la franja lleva al paso 2.
        if (!('Notification' in window) || Notification.permission !== 'default' || visto('trazaAvisoPush')) return;
        const a = document.createElement('a'); a.href = '/notificaciones/app#activar-push'; a.textContent = 'Activar';
        franja('🔔 Activa las notificaciones para enterarte de avisos, exámenes y eventos.', a, 'trazaAvisoPush');
      } else if (ios && !barra && ofrecer()) {
        // iPhone y iPad no ofrecen instalación con un toque: la franja lleva a los pasos de Safari.
        const a = document.createElement('a'); a.href = '/notificaciones/app#instalar'; a.textContent = 'Ver cómo';
        barra = franja(invitacion, a, 'trazaAvisoInstalar');
      }
    });
  })();</script>
