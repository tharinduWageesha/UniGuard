/**
 * UniGuard Security Officer Minimalist Chat Widget
 * Pure Vanilla JS (Zero Frameworks).
 *
 * Automatically injects a message icon button right after the notification icon
 * in the topbar of CSO, OIC, and JSO portals, opening a minimalist chat box
 * supporting text messages, images, and file attachments with strict role permissions.
 */
(function (window, document) {
  'use strict';

  if (window.__ugOfficerChatLoaded) return;
  window.__ugOfficerChatLoaded = true;

  const API_BASE = '/Uniguard/BackEnd/index.php';

  function detectPortalRole() {
    const p = decodeURIComponent(window.location.pathname).replace(/\\/g, '/').toLowerCase();
    if (p.includes('/cso/')) return 'cso';
    if (p.includes('/oic/')) return 'oic';
    if (p.includes('/jso/')) return 'jso';
    return '';
  }

  function getViewerHints() {
    const portalRole = detectPortalRole();
    let viewerId = '';
    try {
      const raw = sessionStorage.getItem('uniguard_user');
      if (raw) {
        const u = JSON.parse(raw);
        const r = String(u.role || '').toLowerCase();
        const uNorm = r.includes('chief') || r === 'cso'
          ? 'cso'
          : (r.includes('officer in charge') || r === 'oic'
            ? 'oic'
            : (r.includes('junior') || r === 'jso' || r === 'security officer' ? 'jso' : ''));
        if (uNorm === portalRole && u.id) {
          viewerId = String(u.id);
        }
      }
    } catch (e) {}
    return { viewer_role: portalRole, viewer_id: viewerId };
  }

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatTime(ts) {
    if (!ts) return '';
    const d = new Date(String(ts).replace(' ', 'T'));
    if (isNaN(d.getTime())) return '';
    return d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
  }

  function formatDay(ts) {
    if (!ts) return '';
    const d = new Date(String(ts).replace(' ', 'T'));
    if (isNaN(d.getTime())) return '';
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    const day = new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    if (day === today) return 'Today';
    if (day === today - 86400000) return 'Yesterday';
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  }

  function formatSize(bytes) {
    if (!bytes) return '';
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
  }

  const Chat = {
    isOpen: false,
    me: null,
    contacts: [],
    activePeer: null, // { role, id, name, role_label, sector }
    messages: [],
    lastMsgId: 0,
    pendingFile: null,
    searchQuery: '',
    pollTimer: null,
    sending: false,

    init() {
      const portalRole = detectPortalRole();
      if (!portalRole) return;

      this.injectTriggerButton();
      this.injectPanelDom();
      this.bindEvents();
      this.pollUnread();
      this.startPolling();
    },

    injectTriggerButton() {
      if (document.getElementById('ugChatTriggerBtn')) return;

      const notifWrap = document.querySelector('.topbar-right .notification-wrapper')
        || document.querySelector('.topbar .notification-wrapper');
      const topbarRight = document.querySelector('.topbar-right');
      if (!notifWrap && !topbarRight) return;

      const wrap = document.createElement('div');
      wrap.className = 'ug-chat-trigger-wrap';
      wrap.innerHTML = ''
        + '<button type="button" id="ugChatTriggerBtn" class="ug-chat-trigger" title="Officer Messages" aria-label="Officer Messages">'
        +   '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
        +     '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>'
        +   '</svg>'
        +   '<span id="ugChatBadge" class="ug-chat-badge">0</span>'
        + '</button>';

      if (notifWrap && notifWrap.parentNode) {
        notifWrap.parentNode.insertBefore(wrap, notifWrap.nextSibling);
      } else if (topbarRight) {
        topbarRight.insertBefore(wrap, topbarRight.firstChild);
      }
    },

    injectPanelDom() {
      if (document.getElementById('ugChatPanel')) return;

      const panel = document.createElement('div');
      panel.id = 'ugChatPanel';
      panel.className = 'ug-chat-panel';
      panel.innerHTML = ''
        + '<div class="ug-chat-head">'
        +   '<div class="ug-chat-head-left">'
        +     '<h3 class="ug-chat-head-title">Officer Chat</h3>'
        +     '<span id="ugChatMeTag" class="ug-chat-head-me"></span>'
        +   '</div>'
        +   '<button type="button" id="ugChatCloseBtn" class="ug-chat-close" title="Close">&times;</button>'
        + '</div>'
        + '<div class="ug-chat-body">'
        +   '<div class="ug-chat-contacts">'
        +     '<div class="ug-chat-search-box">'
        +       '<input type="text" id="ugChatSearch" class="ug-chat-search" placeholder="Search name or position...">'
        +     '</div>'
        +     '<div id="ugChatContactList" class="ug-chat-contact-list">'
        +       '<div class="ug-chat-empty">Loading officers...</div>'
        +     '</div>'
        +   '</div>'
        +   '<div class="ug-chat-thread">'
        +     '<div class="ug-chat-peer-bar">'
        +       '<button type="button" id="ugChatBackBtn" class="ug-chat-back">&larr;</button>'
        +       '<div>'
        +         '<div id="ugChatPeerName" class="ug-chat-peer-name">Select an officer</div>'
        +         '<div id="ugChatPeerSub" class="ug-chat-peer-sub">Choose a contact to start messaging</div>'
        +       '</div>'
        +     '</div>'
        +     '<div id="ugChatMessages" class="ug-chat-messages">'
        +       '<div class="ug-chat-empty">Select a security officer on the left to send messages, images, or files.</div>'
        +     '</div>'
        +     '<div id="ugChatPendingAtt" class="ug-chat-pending-att">'
        +       '<span id="ugChatPendingName" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>'
        +       '<button type="button" id="ugChatRemoveAtt" class="ug-chat-pending-remove" title="Remove attachment">&times;</button>'
        +     '</div>'
        +     '<form id="ugChatComposer" class="ug-chat-composer disabled">'
        +       '<input type="file" id="ugChatFileInput" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.ppt,.pptx,.zip" style="display:none;">'
        +       '<button type="button" id="ugChatAttachBtn" class="ug-chat-icon-btn" title="Attach image or file">'
        +         '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
        +           '<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path>'
        +         '</svg>'
        +       '</button>'
        +       '<input type="text" id="ugChatInput" class="ug-chat-input" placeholder="Write a message..." autocomplete="off">'
        +       '<button type="submit" id="ugChatSendBtn" class="ug-chat-send">Send</button>'
        +     '</form>'
        +   '</div>'
        + '</div>';
      document.body.appendChild(panel);

      const lightbox = document.createElement('div');
      lightbox.id = 'ugChatLightbox';
      lightbox.className = 'ug-chat-lightbox';
      lightbox.innerHTML = '<img id="ugChatLightboxImg" src="" alt="Preview">';
      lightbox.addEventListener('click', () => lightbox.classList.remove('open'));
      document.body.appendChild(lightbox);
    },

    bindEvents() {
      const trigger = document.getElementById('ugChatTriggerBtn');
      const closeBtn = document.getElementById('ugChatCloseBtn');
      const searchEl = document.getElementById('ugChatSearch');
      const backBtn = document.getElementById('ugChatBackBtn');
      const attachBtn = document.getElementById('ugChatAttachBtn');
      const fileInput = document.getElementById('ugChatFileInput');
      const removeAtt = document.getElementById('ugChatRemoveAtt');
      const composer = document.getElementById('ugChatComposer');
      const msgInput = document.getElementById('ugChatInput');

      if (trigger) {
        trigger.addEventListener('click', (e) => {
          e.stopPropagation();
          this.toggle();
        });
      }
      if (closeBtn) {
        closeBtn.addEventListener('click', () => this.close());
      }
      if (backBtn) {
        backBtn.addEventListener('click', () => {
          const panel = document.getElementById('ugChatPanel');
          if (panel) panel.classList.remove('has-peer');
        });
      }
      if (searchEl) {
        searchEl.addEventListener('input', () => {
          this.searchQuery = searchEl.value.trim().toLowerCase();
          this.renderContacts();
        });
      }
      if (attachBtn && fileInput) {
        attachBtn.addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => {
          if (fileInput.files && fileInput.files[0]) {
            this.setPendingFile(fileInput.files[0]);
          }
        });
      }
      if (removeAtt) {
        removeAtt.addEventListener('click', () => this.clearPendingFile());
      }
      if (msgInput) {
        msgInput.addEventListener('paste', (e) => {
          const items = (e.clipboardData && e.clipboardData.items) || [];
          for (let i = 0; i < items.length; i++) {
            if (items[i].type && items[i].type.indexOf('image/') === 0) {
              const file = items[i].getAsFile();
              if (file) {
                this.setPendingFile(file);
                break;
              }
            }
          }
        });
      }
      if (composer) {
        composer.addEventListener('submit', (e) => {
          e.preventDefault();
          this.sendMessage();
        });
      }

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          const lb = document.getElementById('ugChatLightbox');
          if (lb && lb.classList.contains('open')) {
            lb.classList.remove('open');
          } else if (this.isOpen) {
            this.close();
          }
        }
      });
    },

    toggle() {
      if (this.isOpen) this.close();
      else this.open();
    },

    open() {
      this.isOpen = true;
      const panel = document.getElementById('ugChatPanel');
      const trigger = document.getElementById('ugChatTriggerBtn');
      if (panel) panel.classList.add('open');
      if (trigger) trigger.classList.add('open');
      this.loadContacts();
      if (this.activePeer) {
        this.loadMessages(false);
      }
    },

    close() {
      this.isOpen = false;
      const panel = document.getElementById('ugChatPanel');
      const trigger = document.getElementById('ugChatTriggerBtn');
      if (panel) panel.classList.remove('open');
      if (trigger) trigger.classList.remove('open');
    },

    async openWith(role, id) {
      this.open();
      await this.loadContacts();
      const target = this.contacts.find(
        (c) => c.role === String(role).toLowerCase() && Number(c.id) === Number(id)
      );
      if (target) {
        this.selectPeer(target);
      }
    },

    setPendingFile(file) {
      if (file.size > 10 * 1024 * 1024) {
        alert('File size must be under 10 MB.');
        return;
      }
      this.pendingFile = file;
      const bar = document.getElementById('ugChatPendingAtt');
      const nameEl = document.getElementById('ugChatPendingName');
      if (nameEl) nameEl.textContent = 'Attached: ' + file.name + ' (' + formatSize(file.size) + ')';
      if (bar) bar.classList.add('show');
    },

    clearPendingFile() {
      this.pendingFile = null;
      const bar = document.getElementById('ugChatPendingAtt');
      const fileInput = document.getElementById('ugChatFileInput');
      if (bar) bar.classList.remove('show');
      if (fileInput) fileInput.value = '';
    },

    updateBadge(count) {
      const badge = document.getElementById('ugChatBadge');
      if (!badge) return;
      const n = Number(count || 0);
      if (n > 0) {
        badge.textContent = n > 99 ? '99+' : String(n);
        badge.style.display = 'inline-block';
      } else {
        badge.style.display = 'none';
      }
    },

    async pollUnread() {
      const hints = getViewerHints();
      const qs = new URLSearchParams({
        action: 'chat_unread_count',
        viewer_role: hints.viewer_role,
        viewer_id: hints.viewer_id,
      });
      try {
        const res = await fetch(API_BASE + '?' + qs.toString(), { credentials: 'include' });
        const json = await res.json();
        if (json.status === 'success') {
          this.updateBadge(json.unread_count);
        }
      } catch (e) {}
    },

    async loadContacts() {
      const hints = getViewerHints();
      const qs = new URLSearchParams({
        action: 'chat_get_contacts',
        viewer_role: hints.viewer_role,
        viewer_id: hints.viewer_id,
      });
      try {
        const res = await fetch(API_BASE + '?' + qs.toString(), { credentials: 'include' });
        const json = await res.json();
        if (json.status === 'success') {
          this.me = json.me;
          this.contacts = json.contacts || [];
          this.updateBadge(json.total_unread);

          const meTag = document.getElementById('ugChatMeTag');
          if (meTag && this.me) {
            meTag.textContent = this.me.role_label + (this.me.sector ? ' · ' + this.me.sector : '');
          }
          this.renderContacts();
        }
      } catch (e) {
        console.error('Failed to load chat contacts:', e);
      }
    },

    renderContacts() {
      const listEl = document.getElementById('ugChatContactList');
      if (!listEl) return;

      const q = this.searchQuery;
      const filtered = this.contacts.filter((c) => {
        if (!q) return true;
        const hay = (c.name + ' ' + c.role_label + ' ' + c.position + ' ' + (c.sector || '') + ' ' + (c.badge_id || '')).toLowerCase();
        return hay.includes(q);
      });

      if (!filtered.length) {
        listEl.innerHTML = '<div class="ug-chat-empty">No matching officers found.</div>';
        return;
      }

      listEl.innerHTML = filtered.map((c) => {
        const isActive = this.activePeer && this.activePeer.role === c.role && Number(this.activePeer.id) === Number(c.id);
        const sub = c.last_message
          ? (c.last_from_me ? 'You: ' + c.last_message : c.last_message)
          : (c.sector || c.position);

        return '<div class="ug-chat-contact' + (isActive ? ' active' : '') + '" data-role="' + esc(c.role) + '" data-id="' + esc(c.id) + '">'
          + '<span class="ug-chat-avatar">' + esc(c.initials) + '</span>'
          + '<div class="ug-chat-cinfo">'
          +   '<div class="ug-chat-crow">'
          +     '<span class="ug-chat-cname">' + esc(c.name) + '</span>'
          +     '<span class="ug-chat-role ' + esc(c.role) + '">' + esc(c.role_label) + '</span>'
          +   '</div>'
          +   '<div class="ug-chat-csub">' + esc(sub) + '</div>'
          + '</div>'
          + (c.unread_count > 0 ? '<span class="ug-chat-unread-pill">' + esc(c.unread_count) + '</span>' : '')
          + '</div>';
      }).join('');

      listEl.querySelectorAll('.ug-chat-contact').forEach((el) => {
        el.addEventListener('click', () => {
          const role = el.getAttribute('data-role');
          const id = Number(el.getAttribute('data-id'));
          const found = this.contacts.find((c) => c.role === role && Number(c.id) === id);
          if (found) this.selectPeer(found);
        });
      });
    },

    selectPeer(peer) {
      this.activePeer = peer;
      this.messages = [];
      this.lastMsgId = 0;
      this.clearPendingFile();

      const panel = document.getElementById('ugChatPanel');
      const nameEl = document.getElementById('ugChatPeerName');
      const subEl = document.getElementById('ugChatPeerSub');
      const composer = document.getElementById('ugChatComposer');
      const input = document.getElementById('ugChatInput');

      if (panel) panel.classList.add('has-peer');
      if (nameEl) nameEl.textContent = peer.name;
      if (subEl) subEl.textContent = peer.position + (peer.sector ? ' · ' + peer.sector : '');
      if (composer) composer.classList.remove('disabled');

      // Optimistically clear unread pill on selected contact
      peer.unread_count = 0;
      this.renderContacts();
      this.loadMessages(false);
      if (input) input.focus();
    },

    async loadMessages(incremental) {
      if (!this.activePeer) return;
      const hints = getViewerHints();
      const qs = new URLSearchParams({
        action: 'chat_get_messages',
        peer_role: this.activePeer.role,
        peer_id: String(this.activePeer.id),
        viewer_role: hints.viewer_role,
        viewer_id: hints.viewer_id,
      });
      if (incremental && this.lastMsgId > 0) {
        qs.set('after_id', String(this.lastMsgId));
      }

      try {
        const res = await fetch(API_BASE + '?' + qs.toString(), { credentials: 'include' });
        const json = await res.json();
        if (json.status === 'success') {
          const incoming = json.messages || [];
          if (incremental) {
            if (incoming.length > 0) {
              const existingIds = new Set(this.messages.map((m) => m.id));
              incoming.forEach((m) => {
                if (!existingIds.has(m.id)) this.messages.push(m);
              });
              this.lastMsgId = this.messages[this.messages.length - 1].id;
              this.renderMessages(true);
              this.pollUnread();
            }
          } else {
            this.messages = incoming;
            this.lastMsgId = incoming.length ? incoming[incoming.length - 1].id : 0;
            this.renderMessages(true);
            this.pollUnread();
          }
        }
      } catch (e) {
        console.error('Failed to load messages:', e);
      }
    },

    renderMessages(scrollToBottom) {
      const box = document.getElementById('ugChatMessages');
      if (!box) return;

      if (!this.messages.length) {
        box.innerHTML = '<div class="ug-chat-empty">No messages yet. Say hello or share an image/file.</div>';
        return;
      }

      let lastDay = '';
      const html = [];
      this.messages.forEach((m) => {
        const day = formatDay(m.created_at);
        if (day && day !== lastDay) {
          html.push('<div class="ug-chat-day">' + esc(day) + '</div>');
          lastDay = day;
        }

        let attHtml = '';
        if (m.attachment_url) {
          if (m.attachment_type === 'image') {
            attHtml = '<div class="ug-chat-img-wrap"><img class="ug-chat-img" src="' + esc(m.attachment_url) + '" alt="' + esc(m.attachment_name || 'Image') + '"></div>';
          } else {
            attHtml = '<a class="ug-chat-file-chip" href="' + esc(m.attachment_url) + '" target="_blank" download="' + esc(m.attachment_name || 'file') + '">'
              + '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>'
              + '<span style="min-width:0;display:flex;flex-direction:column;">'
              +   '<span class="ug-chat-file-name">' + esc(m.attachment_name || 'Attachment') + '</span>'
              +   (m.attachment_size ? '<span class="ug-chat-file-size">' + esc(formatSize(m.attachment_size)) + '</span>' : '')
              + '</span>'
              + '</a>';
          }
        }

        html.push(
          '<div class="ug-chat-msg ' + (m.from_me ? 'out' : 'in') + '">'
          + '<div class="ug-chat-bubble">'
          +   (m.message ? '<div>' + esc(m.message) + '</div>' : '')
          +   attHtml
          + '</div>'
          + '<span class="ug-chat-time">' + esc(formatTime(m.created_at)) + '</span>'
          + '</div>'
        );
      });

      box.innerHTML = html.join('');

      box.querySelectorAll('.ug-chat-img').forEach((img) => {
        img.addEventListener('click', () => {
          const lb = document.getElementById('ugChatLightbox');
          const lbImg = document.getElementById('ugChatLightboxImg');
          if (lb && lbImg) {
            lbImg.src = img.src;
            lb.classList.add('open');
          }
        });
      });

      if (scrollToBottom) {
        box.scrollTop = box.scrollHeight;
      }
    },

    async sendMessage() {
      if (!this.activePeer || this.sending) return;
      const input = document.getElementById('ugChatInput');
      const sendBtn = document.getElementById('ugChatSendBtn');
      const text = input ? input.value.trim() : '';

      if (!text && !this.pendingFile) return;

      this.sending = true;
      if (sendBtn) sendBtn.disabled = true;

      const hints = getViewerHints();
      const fd = new FormData();
      fd.append('action', 'chat_send_message');
      fd.append('peer_role', this.activePeer.role);
      fd.append('peer_id', String(this.activePeer.id));
      fd.append('viewer_role', hints.viewer_role);
      fd.append('viewer_id', hints.viewer_id);
      fd.append('message', text);
      if (this.pendingFile) {
        fd.append('attachment', this.pendingFile);
      }

      try {
        const res = await fetch(API_BASE + '?action=chat_send_message', {
          method: 'POST',
          body: fd,
          credentials: 'include',
        });
        const json = await res.json();
        if (json.status === 'success' && json.message) {
          if (input) input.value = '';
          this.clearPendingFile();
          this.messages.push(json.message);
          this.lastMsgId = json.message.id;
          this.renderMessages(true);
          this.loadContacts();
        } else {
          alert(json.message || 'Unable to send message.');
        }
      } catch (e) {
        alert('Connection error while sending message.');
      } finally {
        this.sending = false;
        if (sendBtn) sendBtn.disabled = false;
        if (input) input.focus();
      }
    },

    startPolling() {
      if (this.pollTimer) clearInterval(this.pollTimer);
      this.pollTimer = setInterval(() => {
        if (this.isOpen) {
          this.loadContacts();
          if (this.activePeer) {
            this.loadMessages(true);
          }
        } else {
          this.pollUnread();
        }
      }, 4000);
    },
  };

  window.UniGuardChat = Chat;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => Chat.init());
  } else {
    Chat.init();
  }
})(window, document);
