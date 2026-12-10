/**
 * Un solo poll del header: notificaciones + aprobaciones + tickets (GET /nav/contadores).
 * Los scripts de badge individuales solo manejan click/feed; no polléan.
 */
(function () {
    var url = window.navContadoresUrl || '';
    if (!url) {
        var meta = document.querySelector('meta[name="nav-contadores-url"]');
        if (meta) {
            url = meta.getAttribute('content') || '';
        }
    }
    if (!url) {
        return;
    }

    var POLL_MS = 60000;
    var notifBadge = document.getElementById('anita-notif-badge');
    var aprobLink = document.getElementById('anita-nav-aprobaciones');
    var aprobBadge = document.getElementById('anita-aprob-badge');
    var ticketLinks = document.querySelectorAll('[data-bandeja-ticket-contador]');
    var ticketBadges = document.querySelectorAll('.js-bandeja-ticket-badge');

    var lastNotif = parseInt((notifBadge && notifBadge.textContent) || '0', 10) || 0;
    var lastAprob = parseInt((aprobLink && aprobLink.getAttribute('data-count')) || '0', 10) || 0;
    var lastTickets = 0;
    if (ticketLinks.length) {
        lastTickets = parseInt(ticketLinks[0].getAttribute('data-count') || '0', 10) || 0;
    }
    var notifLoadedOnce = lastNotif > 0 || !!(notifBadge && !notifBadge.classList.contains('d-none'));

    function label(n) {
        return n > 99 ? '99+' : String(n);
    }

    function showToast(html, ttl) {
        var prev = document.getElementById('anita-inbox-live-toast');
        if (prev) {
            prev.remove();
        }
        var el = document.createElement('div');
        el.id = 'anita-inbox-live-toast';
        el.className = 'anita-inbox-toast';
        el.innerHTML = html;
        document.body.appendChild(el);
        setTimeout(function () {
            if (el.parentNode) {
                el.parentNode.removeChild(el);
            }
        }, ttl || 6000);
    }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function applyNotif(n) {
        n = Math.max(0, parseInt(n, 10) || 0);
        if (n > lastNotif && notifLoadedOnce) {
            showToast(n === 1 ? 'Tenés 1 aviso nuevo' : ('Tenés ' + n + ' avisos nuevos'), 6000);
        }
        lastNotif = n;
        notifLoadedOnce = true;
        if (!notifBadge) {
            return;
        }
        notifBadge.textContent = label(n);
        if (n > 0) {
            notifBadge.classList.remove('d-none');
        } else {
            notifBadge.classList.add('d-none');
        }
    }

    function applyAprob(n) {
        n = Math.max(0, parseInt(n, 10) || 0);
        if (n > lastAprob && aprobLink) {
            showToast(
                'Tenés pendientes nuevos en aprobaciones (' + esc(label(n)) + '). '
                + '<a href="' + esc(aprobLink.getAttribute('href') || '#') + '">Abrir bandeja</a>',
                8000
            );
        }
        lastAprob = n;
        if (aprobLink) {
            aprobLink.setAttribute('data-count', String(n));
        }
        if (!aprobBadge) {
            return;
        }
        aprobBadge.textContent = label(n);
        if (n > 0) {
            aprobBadge.classList.remove('d-none');
        } else {
            aprobBadge.classList.add('d-none');
        }
    }

    function applyTickets(n) {
        n = Math.max(0, parseInt(n, 10) || 0);
        lastTickets = n;
        for (var i = 0; i < ticketLinks.length; i++) {
            ticketLinks[i].setAttribute('data-count', String(n));
        }
        for (var j = 0; j < ticketBadges.length; j++) {
            ticketBadges[j].textContent = label(n);
            if (n > 0) {
                ticketBadges[j].classList.remove('d-none');
            } else {
                ticketBadges[j].classList.add('d-none');
            }
        }
    }

    function poll() {
        if (document.hidden) {
            return;
        }
        fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                if (!j || !j.ok) {
                    return;
                }
                if (typeof j.notificaciones !== 'undefined') {
                    applyNotif(j.notificaciones);
                }
                if (typeof j.aprobaciones !== 'undefined') {
                    applyAprob(j.aprobaciones);
                }
                if (typeof j.tickets !== 'undefined') {
                    applyTickets(j.tickets);
                }
            })
            .catch(function () {});
    }

    setInterval(poll, POLL_MS);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            poll();
        }
    });
})();
