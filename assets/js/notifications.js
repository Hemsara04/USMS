/**
 * USMS Notification Bell
 * Polls NotificationController every 10 seconds (paused while the tab is hidden),
 * keeps the unread badge current, renders the dropdown and shows a toast for new arrivals.
 */
(function () {
    'use strict';

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    var PRIORITY = {
        Urgent:    { icon: 'emergency',    color: '#DC2626', bg: '#FEF2F2' },
        Important: { icon: 'announcement', color: '#D97706', bg: '#FFFBEB' },
        Normal:    { icon: 'campaign',     color: '#0F766E', bg: '#F0FDFA' }
    };

    function Bell(root) {
        this.root      = root;
        this.endpoint  = root.getAttribute('data-endpoint');
        this.csrf      = root.getAttribute('data-csrf');
        this.interval  = parseInt(root.getAttribute('data-poll'), 10) || 10000;
        this.btn       = root.querySelector('.usms-notif-btn');
        this.badge     = root.querySelector('.usms-notif-badge');
        this.panel     = root.querySelector('.usms-notif-panel');
        this.summary   = root.querySelector('[data-notif-summary]');
        this.markAll   = root.querySelector('[data-notif-markall]');
        this.panes     = { personal: root.querySelector('[data-notif-pane="personal"]'), announcements: root.querySelector('[data-notif-pane="announcements"]') };
        this.counts    = { personal: root.querySelector('[data-notif-count="personal"]'), announcements: root.querySelector('[data-notif-count="announcements"]') };
        this.tab       = 'personal';
        this.state     = { unread: 0, announcementsNew: 0, latestId: null, annSig: null };
        this.loaded    = false;
        this.stopped   = false;
        this.timer     = null;
        this.bind();
        this.poll(true);
    }

    Bell.prototype.request = function (action, method, body) {
        var opts = {
            method: method || 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        };
        if (opts.method === 'POST') {
            var form = new URLSearchParams(body || {});
            form.append('csrf_token', this.csrf);
            opts.headers['Content-Type'] = 'application/x-www-form-urlencoded';
            opts.headers['X-CSRF-Token'] = this.csrf;
            opts.body = form.toString();
            opts.keepalive = true;
        }
        var self = this;
        return fetch(this.endpoint + '?action=' + encodeURIComponent(action), opts).then(function (res) {
            if (res.status === 401) {         // signed out or session timed out: stop polling quietly
                self.stop();
                throw new Error('unauthenticated');
            }
            return res.json();
        });
    };

    /* ---- Polling --------------------------------------------------------- */
    Bell.prototype.poll = function (first) {
        var self = this;
        if (this.stopped) return;
        var action = (first || this.isOpen()) ? 'feed' : 'count';
        this.request(action).then(function (data) {
            if (!data || !data.ok) return;
            var changed = self.state.latestId !== null && (data.latest_id !== self.state.latestId ||
                data.announcements_sig !== self.state.annSig || data.unread !== self.state.unread);
            var arrived = self.state.latestId !== null && data.latest_id > self.state.latestId;
            var prevLatest = self.state.latestId;

            self.state.unread = data.unread;
            self.state.announcementsNew = data.announcements_new;
            self.state.annSig = data.announcements_sig;
            self.state.latestId = data.latest_id;
            self.updateBadge(arrived);

            if (data.items) {
                // Re-render only when something changed, so an expanded item isn't collapsed mid-read.
                if (!self.loaded || changed) self.render(data);
                if (arrived) self.toastNew(data.items, prevLatest);
            } else if (changed || arrived) {
                // Something new: refresh the list (and toast) without waiting for the dropdown to open.
                self.request('feed').then(function (feed) {
                    if (!feed || !feed.ok) return;
                    self.render(feed);
                    if (arrived) self.toastNew(feed.items, prevLatest);
                }).catch(function () {});
            }
        }).catch(function () {}).then(function () { self.schedule(); });
    };

    Bell.prototype.schedule = function () {
        var self = this;
        clearTimeout(this.timer);
        if (this.stopped) return;
        this.timer = setTimeout(function () {
            if (document.hidden) { self.schedule(); return; }   // pause while the tab is in the background
            self.poll(false);
        }, this.interval);
    };

    Bell.prototype.stop = function () { this.stopped = true; clearTimeout(this.timer); };

    /* ---- Rendering --------------------------------------------------------*/
    Bell.prototype.updateBadge = function (ring) {
        var total = this.state.unread + this.state.announcementsNew;
        this.badge.textContent = total > 99 ? '99+' : String(total);
        this.badge.hidden = total === 0;
        this.btn.setAttribute('aria-label', 'Notifications' + (total ? ' (' + total + ' unread)' : ''));
        if (ring) {
            this.btn.classList.remove('has-unread');
            void this.btn.offsetWidth;   // restart the ring animation
            this.btn.classList.add('has-unread');
        }
        this.setPill('personal', this.state.unread);
        this.setPill('announcements', this.state.announcementsNew);
        if (this.summary) {
            this.summary.textContent = this.state.unread
                ? this.state.unread + ' unread notification' + (this.state.unread === 1 ? '' : 's')
                : 'You’re all caught up';
        }
        if (this.markAll) this.markAll.disabled = this.state.unread === 0;
    };

    Bell.prototype.setPill = function (name, n) {
        var pill = this.counts[name];
        if (!pill) return;
        pill.textContent = n > 99 ? '99+' : String(n);
        pill.hidden = n === 0;
    };

    Bell.prototype.render = function (data) {
        this.loaded = true;
        this.renderPersonal(data.items || []);
        this.renderAnnouncements(data.announcements || []);
    };

    Bell.prototype.renderPersonal = function (items) {
        if (!items.length) {
            this.panes.personal.innerHTML = '<div class="usms-notif-empty"><span class="material-symbols-outlined">notifications_paused</span>' +
                '<strong>No notifications yet</strong>Squad selections, clearance reminders, attendance alerts and other updates will appear here.</div>';
            return;
        }
        this.panes.personal.innerHTML = items.map(function (n) {
            return '<button type="button" class="usms-notif-item' + (n.is_read ? '' : ' is-unread') + '" data-id="' + n.id + '"' +
                (n.link ? ' data-link="' + esc(n.link) + '"' : '') + '>' +
                '<span class="usms-notif-icon" style="background:' + esc(n.bg) + ';color:' + esc(n.color) + '"><span class="material-symbols-outlined">' + esc(n.icon) + '</span></span>' +
                '<span class="usms-notif-content">' +
                    '<span class="usms-notif-meta"><span class="usms-notif-type" style="color:' + esc(n.color) + '">' + esc(n.label) + '</span>' +
                    '<span class="usms-notif-time" title="' + esc(n.time) + '">' + esc(n.ago) + '</span></span>' +
                    '<span class="usms-notif-item-title" style="display:block">' + esc(n.title) + '</span>' +
                    '<span class="usms-notif-msg">' + esc(n.message) + '</span>' +
                '</span>' +
                (n.is_read ? '' : '<span class="usms-notif-dot" aria-label="Unread"></span>') +
            '</button>';
        }).join('');
    };

    Bell.prototype.renderAnnouncements = function (items) {
        if (!items.length) {
            this.panes.announcements.innerHTML = '<div class="usms-notif-empty"><span class="material-symbols-outlined">campaign</span>' +
                '<strong>No active announcements</strong>Official updates from the Sports Council President will appear here.</div>';
            return;
        }
        this.panes.announcements.innerHTML = items.map(function (a) {
            var p = PRIORITY[a.priority] || PRIORITY.Normal;
            return '<button type="button" class="usms-notif-item usms-notif-ann" data-ann="' + a.id + '">' +
                '<span class="usms-notif-icon" style="background:' + p.bg + ';color:' + p.color + '"><span class="material-symbols-outlined">' + p.icon + '</span></span>' +
                '<span class="usms-notif-content">' +
                    '<span class="usms-notif-meta"><span class="usms-notif-type" style="color:' + p.color + '">' + esc(a.priority) +
                    (a.is_new ? '<span class="usms-notif-new">NEW</span>' : '') + '</span>' +
                    '<span class="usms-notif-time" title="' + esc(a.time) + '">' + esc(a.ago) + '</span></span>' +
                    '<span class="usms-notif-item-title" style="display:block">' + esc(a.title) + '</span>' +
                    '<span class="usms-notif-ann-body">' + esc(a.content) +
                        '<span class="usms-notif-ann-foot" style="display:block">' + esc(a.audience) + ' · ' + esc(a.publisher) + '</span></span>' +
                '</span>' +
            '</button>';
        }).join('');
    };

    Bell.prototype.toastNew = function (items, prevLatest) {
        var fresh = (items || []).filter(function (n) { return !n.is_read && n.id > prevLatest; }).slice(0, 3);
        var host = document.querySelector('.usms-notif-toasts');
        if (!fresh.length) return;
        if (!host) {
            host = document.createElement('div');
            host.className = 'usms-notif-toasts';
            host.setAttribute('aria-live', 'polite');
            document.body.appendChild(host);
        }
        var self = this;
        fresh.reverse().forEach(function (n) {
            var t = document.createElement('div');
            t.className = 'usms-notif-toast';
            t.style.borderLeftColor = n.color;
            t.innerHTML = '<span class="usms-notif-icon" style="background:' + esc(n.bg) + ';color:' + esc(n.color) + ';width:30px;height:30px"><span class="material-symbols-outlined">' + esc(n.icon) + '</span></span>' +
                '<div><strong>' + esc(n.title) + '</strong>' + esc(n.message.length > 110 ? n.message.slice(0, 107) + '…' : n.message) + '</div>';
            t.addEventListener('click', function () { self.openItem(n.id, n.link); t.remove(); });
            host.appendChild(t);
            setTimeout(function () {
                t.classList.add('is-leaving');
                setTimeout(function () { t.remove(); }, 300);
            }, 7000);
        });
    };

    /* ---- Interaction ------------------------------------------------------*/
    Bell.prototype.isOpen = function () { return !this.panel.hidden; };

    Bell.prototype.open = function () {
        // Close the host page's other header dropdowns (e.g. profile popover)
        document.querySelectorAll('.header-dropdown-menu.active').forEach(function (m) { m.classList.remove('active'); });
        this.panel.hidden = false;
        this.btn.setAttribute('aria-expanded', 'true');
        if (!this.loaded) this.poll(true);
        if (this.tab === 'announcements') this.seeAnnouncements();
    };

    Bell.prototype.close = function () {
        this.panel.hidden = true;
        this.btn.setAttribute('aria-expanded', 'false');
    };

    Bell.prototype.switchTab = function (name) {
        var self = this;
        this.tab = name;
        this.root.querySelectorAll('[data-notif-tab]').forEach(function (b) {
            var on = b.getAttribute('data-notif-tab') === name;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        Object.keys(this.panes).forEach(function (k) { self.panes[k].hidden = k !== name; });
        if (name === 'announcements') this.seeAnnouncements();
    };

    Bell.prototype.seeAnnouncements = function () {
        if (!this.state.announcementsNew) return;
        var self = this;
        this.request('announcements_seen', 'POST').then(function () {
            self.state.announcementsNew = 0;
            self.updateBadge(false);
        }).catch(function () {});
    };

    Bell.prototype.openItem = function (id, link) {
        var self = this;
        var done = function () { if (link) window.location.href = link; };
        this.request('mark_read', 'POST', { id: id }).then(function (data) {
            if (data && typeof data.unread === 'number') { self.state.unread = data.unread; self.updateBadge(false); }
        }).catch(function () {}).then(done);
    };

    Bell.prototype.bind = function () {
        var self = this;
        this.btn.addEventListener('click', function (e) {
            e.stopPropagation();
            self.isOpen() ? self.close() : self.open();
        });
        this.root.querySelectorAll('[data-notif-tab]').forEach(function (b) {
            b.addEventListener('click', function () { self.switchTab(b.getAttribute('data-notif-tab')); });
        });
        this.panel.addEventListener('click', function (e) {
            var item = e.target.closest('.usms-notif-item');
            if (!item) return;
            if (item.hasAttribute('data-ann')) {
                item.classList.toggle('is-expanded');
                return;
            }
            var id = parseInt(item.getAttribute('data-id'), 10);
            var link = item.getAttribute('data-link');
            if (item.classList.contains('is-unread')) {
                item.classList.remove('is-unread');
                var dot = item.querySelector('.usms-notif-dot');
                if (dot) dot.remove();
                self.openItem(id, link);
            } else if (link) {
                window.location.href = link;
            }
            if (!link) item.classList.toggle('is-expanded');
        });
        if (this.markAll) {
            this.markAll.addEventListener('click', function () {
                self.request('mark_all_read', 'POST').then(function (data) {
                    self.state.unread = data && typeof data.unread === 'number' ? data.unread : 0;
                    self.updateBadge(false);
                    self.panes.personal.querySelectorAll('.is-unread').forEach(function (el) { el.classList.remove('is-unread'); });
                    self.panes.personal.querySelectorAll('.usms-notif-dot').forEach(function (el) { el.remove(); });
                }).catch(function () {});
            });
        }
        document.addEventListener('click', function (e) {
            if (self.isOpen() && !self.root.contains(e.target)) self.close();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && self.isOpen()) { self.close(); self.btn.focus(); }
        });
        // Opening another header dropdown closes the bell
        document.querySelectorAll('.header-dropdown-wrap > button, .header-dropdown-wrap > .icon-btn').forEach(function (b) {
            if (!self.root.contains(b)) b.addEventListener('click', function () { self.close(); });
        });
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && !self.stopped) { clearTimeout(self.timer); self.poll(false); }
        });
    };

    function init() {
        document.querySelectorAll('.usms-notif').forEach(function (root) {
            if (!root.__usmsBell) root.__usmsBell = new Bell(root);
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
