import './bootstrap';

// Sonner-equivalent lightweight toast notification system
window.cgvToast = function (message, type = 'info') {
  const container = document.getElementById('cgv-toast-container');
  if (!container) return;

  const toneStyles = {
    success: 'bg-[#141620] text-emerald-300 border-emerald-500/35',
    error: 'bg-[#141620] text-rose-300 border-rose-500/35',
    warning: 'bg-[#141620] text-amber-300 border-amber-500/35',
    info: 'bg-[#141620] text-slate-100 border-white/15',
  };

  const dotColors = {
    success: 'bg-emerald-400',
    error: 'bg-rose-400',
    warning: 'bg-amber-400',
    info: 'bg-[#D92D43]',
  };

  const toast = document.createElement('div');
  toast.className = `pointer-events-auto flex items-center gap-2.5 rounded-xl border px-4 py-3 text-xs font-medium shadow-2xl transition-all duration-300 translate-y-2 opacity-0 ${toneStyles[type] || toneStyles.info}`;
  toast.innerHTML = `<span class="size-2 rounded-full shrink-0 ${dotColors[type] || dotColors.info}"></span><span>${String(message).replace(/[<>&"]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]))}</span>`;
  container.appendChild(toast);

  requestAnimationFrame(() => {
    toast.classList.remove('translate-y-2', 'opacity-0');
  });

  setTimeout(() => {
    toast.classList.add('opacity-0', '-translate-y-1');
    setTimeout(() => toast.remove(), 300);
  }, 3400);
};

// Dialog modal open / close helpers
window.cgvOpenModal = function (id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.remove('hidden');
  el.classList.add('flex');
};

window.cgvCloseModal = function (id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.add('hidden');
  el.classList.remove('flex');
};

window.__cgvHeroActiveIdx = 0;

function cgvCaptureFirstFrameFallback(video, img) {
  if (!video || !img || video.dataset.thumbCaptured === '1') return;
  try {
    const w = video.videoWidth;
    const h = video.videoHeight;
    if (!w || !h) return;
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    ctx.drawImage(video, 0, 0, w, h);
    const dataUrl = canvas.toDataURL('image/jpeg', 0.88);
    if (dataUrl && dataUrl.length > 100) {
      video.poster = dataUrl;
      if (img.dataset.hasServerPoster !== '1') {
        img.src = dataUrl;
      }
      video.dataset.thumbCaptured = '1';
    }
  } catch (_) {}
}

function cgvUnmountHeroMedia(wrap) {
  const layer = wrap.querySelector('[data-hero-video-layer]');
  if (layer) {
    layer.classList.add('opacity-0');
    layer.classList.remove('opacity-100');
  }

  const mp4 = wrap.querySelector('video[data-hero-mp4]');
  if (mp4) {
    mp4.pause();
  }
}

function cgvMountHeroMedia(wrap) {
  if (!wrap || wrap.dataset.hasVideo !== '1' || wrap.dataset.heroMode !== 'video') return;
  const video = wrap.querySelector('video[data-hero-mp4]');
  const img = wrap.querySelector('[data-hero-image]');
  if (!video) return;

  const src = video.dataset.src;
  if (!src) return;

  const reveal = () => {
    if (!wrap.classList.contains('opacity-0') && wrap.dataset.heroMode === 'video') {
      cgvCaptureFirstFrameFallback(video, img);
      video.classList.remove('opacity-0');
      video.classList.add('opacity-100');
    }
  };

  if (video.dataset.listenersBound !== '1') {
    video.dataset.listenersBound = '1';
    video.addEventListener('loadeddata', () => cgvCaptureFirstFrameFallback(video, img));
    video.addEventListener('playing', reveal);
    video.addEventListener('timeupdate', () => {
      if (video.classList.contains('opacity-0') && video.readyState >= 2) {
        reveal();
      }
    });
  }

  if (video.getAttribute('src') !== src) {
    video.classList.add('opacity-0');
    video.classList.remove('opacity-100');
    video.src = src;
    video.muted = true;
    video.load();
  } else if (video.readyState >= 2) {
    reveal();
  }

  video.muted = true;
  video.play()?.catch(() => {});
}

window.cgvIsActiveHeroVideo = function () {
  const bgs = Array.from(document.querySelectorAll('[data-hero-bg]'));
  const activeEl = bgs[window.__cgvHeroActiveIdx] || bgs[0];
  return Boolean(activeEl && activeEl.dataset.hasVideo === '1' && activeEl.dataset.heroMode === 'video');
};

window.cgvSyncHeroSlideMedia = function (activeIdx) {
  window.__cgvHeroActiveIdx = activeIdx;
  let activeEl = null;

  document.querySelectorAll('[data-hero-bg]').forEach((el, i) => {
    const isCurrent = i === activeIdx;
    el.classList.toggle('opacity-100', isCurrent);
    el.classList.toggle('scale-100', isCurrent);
    el.classList.toggle('opacity-0', !isCurrent);
    el.classList.toggle('scale-105', !isCurrent);
    el.classList.toggle('pointer-events-none', !isCurrent);

    if (isCurrent) {
      activeEl = el;
    } else {
      cgvUnmountHeroMedia(el);
    }
  });

  if (activeEl) {
    if (activeEl.dataset.hasVideo === '1' && activeEl.dataset.heroMode === 'video') {
      cgvMountHeroMedia(activeEl);
    } else {
      cgvUnmountHeroMedia(activeEl);
    }
  }
};

document.addEventListener('DOMContentLoaded', () => {
  if (document.querySelector('[data-hero-bg]')) {
    window.cgvSyncHeroSlideMedia(0);
  }
});

window.cgvOpenSystemModal = function (kind, onPrimaryConfirm = null) {
  window.__cgvModalConfirmCallback = typeof onPrimaryConfirm === 'function' ? onPrimaryConfirm : null;
  document.querySelectorAll('[data-system-modal-item]').forEach((node) => {
    node.classList.toggle('hidden', node.getAttribute('data-system-modal-item') !== kind);
  });
  window.cgvOpenModal('cgv-system-modal-overlay');
};

window.cgvHandleSystemModalPrimary = function (btn) {
  const kind = btn.dataset.modalKind || '';
  const isOverlay = btn.dataset.overlay === '1';
  const opensModal = btn.dataset.primaryOpens || '';
  const toastMsg = btn.dataset.toast || '';
  const toastType = btn.dataset.toastType || 'info';
  const title = btn.dataset.title || '';

  if (!isOverlay) {
    window.cgvOpenSystemModal(kind);
    return;
  }

  if (opensModal) {
    window.cgvOpenSystemModal(opensModal);
    if (toastMsg) {
      window.cgvToast(toastMsg, toastType);
    }
    return;
  }

  const cb = window.__cgvModalConfirmCallback;
  window.__cgvModalConfirmCallback = null;
  window.cgvCloseModal('cgv-system-modal-overlay');

  if (typeof cb === 'function') {
    cb(kind);
    return;
  }

  window.cgvToast(toastMsg || `${title}: Đã xác nhận thao tác`, toastType);
};

window.cgvDismissSystemModal = function (btn, isTertiary = false) {
  const isOverlay = btn.dataset.overlay === '1';
  const title = btn.dataset.title || '';
  window.__cgvModalConfirmCallback = null;

  if (!isOverlay) {
    window.cgvToast(isTertiary ? 'Đã hủy thao tác.' : `Đã đóng thẻ trạng thái: ${title}`, 'info');
    return;
  }

  window.cgvCloseModal('cgv-system-modal-overlay');
};

window.cgvFormatVnd = function (amount) {
  return Number(amount || 0).toLocaleString('vi-VN') + ' đ';
};

window.cgvPostJson = async function (url, payload, options = {}) {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const timeoutMs = Number(options.timeoutMs || 30000);
  const ctrl = new AbortController();
  let timedOut = false;

  const onExternalAbort = () => ctrl.abort();
  if (options.signal) {
    if (options.signal.aborted) {
      return { ok: false, aborted: true };
    }
    options.signal.addEventListener('abort', onExternalAbort, { once: true });
  }

  const timer = timeoutMs > 0
    ? setTimeout(() => {
        timedOut = true;
        ctrl.abort();
      }, timeoutMs)
    : null;

  try {
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': token,
      },
      body: JSON.stringify(payload),
      signal: ctrl.signal,
    });

    const text = await res.text();
    let parsed = null;
    if (text) {
      try {
        parsed = JSON.parse(text);
      } catch (_) {
        parsed = null;
      }
    }

    if (parsed && typeof parsed === 'object') {
      return parsed;
    }

    return {
      ok: false,
      status: res.status,
      message: res.status === 419
        ? 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.'
        : `Máy chủ phản hồi lỗi (HTTP ${res.status}). Vui lòng thử lại.`,
    };
  } catch (err) {
    if (err?.name === 'AbortError' && !timedOut) {
      return { ok: false, aborted: true };
    }
    return {
      ok: false,
      timeout: timedOut,
      message: timedOut
        ? 'Kết nối quá thời gian chờ. Vui lòng thử lại.'
        : 'Không thể kết nối tới máy chủ. Vui lòng kiểm tra mạng và thử lại.',
    };
  } finally {
    if (timer) clearTimeout(timer);
    if (options.signal) {
      options.signal.removeEventListener('abort', onExternalAbort);
    }
  }
};

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    if (typeof window.cgvCloseTrailer === 'function') {
      window.cgvCloseTrailer();
    }
    window.__cgvModalConfirmCallback = null;
    document.querySelectorAll('[data-cgv-modal]').forEach((m) => {
      m.classList.add('hidden');
      m.classList.remove('flex');
    });
    document.querySelectorAll('[data-cgv-dropdown-menu], [data-cgv-popover-panel], [data-cgv-select-menu]').forEach((el) => {
      el.classList.add('hidden');
    });
  }
});

window.cgvCloseTrailer = function () {
  const modal = document.getElementById('cgv-trailer-modal');
  const iframe = document.getElementById('cgv-trailer-iframe');
  const video = document.getElementById('cgv-trailer-video');
  if (iframe) {
    iframe.src = '';
    iframe.classList.add('hidden');
  }
  if (video) {
    video.pause();
    video.removeAttribute('src');
    video.load();
    video.classList.add('hidden');
  }
  if (modal) {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }
};

window.cgvOpenTrailer = function (payload) {
  if (!payload || !payload.src) return;
  const titleEl = document.getElementById('trailer-modal-title');
  const subEl = document.getElementById('trailer-modal-sub');
  const iframe = document.getElementById('cgv-trailer-iframe');
  const video = document.getElementById('cgv-trailer-video');
  if (!iframe || !video) return;

  if (titleEl) titleEl.textContent = `${payload.title || 'Phim CGV'} — Trailer chính thức`;
  if (subEl) {
    const parts = [payload.genre, payload.duration ? `${payload.duration} phút` : null, payload.age ? `Nhãn ${payload.age}` : null, payload.trailerDuration].filter(Boolean);
    subEl.textContent = parts.join(' · ');
  }

  window.cgvCloseTrailer();
  if (payload.type === 'iframe') {
    iframe.src = payload.src;
    iframe.classList.remove('hidden');
  } else {
    video.src = payload.src;
    video.classList.remove('hidden');
    video.play().catch(() => {});
  }
  window.cgvOpenModal('cgv-trailer-modal');
};

document.addEventListener('click', (e) => {
  const target = e.target;
  if (target && target.closest && target.closest('[data-trailer-close]')) {
    window.cgvCloseTrailer();
  }
});

document.addEventListener('click', (e) => {
  const target = e.target;
  if (target && target.hasAttribute('data-cgv-backdrop')) {
    const parent = target.closest('[data-cgv-modal]');
    if (parent) {
      window.__cgvModalConfirmCallback = null;
      parent.classList.add('hidden');
      parent.classList.remove('flex');
    }
  }

  document.querySelectorAll('[data-cgv-dropdown]').forEach((wrap) => {
    const menu = wrap.querySelector('[data-cgv-dropdown-menu]');
    if (menu && !menu.classList.contains('hidden') && !wrap.contains(target)) {
      menu.classList.add('hidden');
    }
  });

  document.querySelectorAll('[data-cgv-popover]').forEach((wrap) => {
    const panel = wrap.querySelector('[data-cgv-popover-panel]');
    if (panel && !panel.classList.contains('hidden') && !wrap.contains(target)) {
      panel.classList.add('hidden');
    }
  });

  document.querySelectorAll('[data-cgv-select-menu]').forEach((menu) => {
    if (menu.classList.contains('hidden')) return;
    const ownerId = menu.getAttribute('data-owner-id');
    const trigger = ownerId ? document.querySelector(`[data-cgv-select-trigger="${ownerId}"]`) : null;
    if (!menu.contains(target) && (!trigger || !trigger.contains(target))) {
      menu.classList.add('hidden');
    }
  });
});

// Upgrade native <select> elements to Radix/shadcn-style borderless custom popovers
window.cgvEnhanceSelects = function () {
  let uid = 0;

  const closeAllMenus = (exceptId = null) => {
    document.querySelectorAll('[data-cgv-select-menu]').forEach((m) => {
      if (m.getAttribute('data-owner-id') !== exceptId) {
        m.classList.add('hidden');
      }
    });
  };

  const escapeHtml = (str) => String(str).replace(/[<>&"]/g, c => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' }[c]));

  document.querySelectorAll('select:not([data-cgv-native])').forEach((sel) => {
    if (sel.dataset.cgvEnhanced === '1') return;
    sel.dataset.cgvEnhanced = '1';

    const id = `cgv-sel-${++uid}`;
    const rawClasses = (sel.className || '').split(/\s+/).filter(Boolean);
    const wrapLayoutClasses = rawClasses.filter(c => /^(w-|min-w-|max-w-|sm:w-|md:w-|lg:w-|flex-1|ml-auto|shrink-0)/.test(c));
    const triggerStyleClasses = rawClasses.filter(c =>
      !/^(w-|min-w-|max-w-|sm:w-|md:w-|lg:w-|flex-1|ml-auto|shrink-0|appearance-none|outline-none|cursor-pointer|border)/.test(c)
    );
    const isDark = Boolean(sel.closest('.dark')) || rawClasses.some(c => c.includes('#1B1D27') || c.includes('#141620'));

    const wrap = document.createElement('div');
    const parentDisplay = sel.parentElement ? window.getComputedStyle(sel.parentElement).display : '';
    const defaultWrapWidth = parentDisplay.includes('grid') ? 'w-full' : 'w-auto shrink-0';
    wrap.className = `relative ${wrapLayoutClasses.length ? wrapLayoutClasses.join(' ') : defaultWrapWidth}`;
    wrap.setAttribute('data-cgv-select-wrap', id);

    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.className = 'sr-only';
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.setAttribute('data-cgv-select-trigger', id);
    trigger.className = `w-full inline-flex items-center justify-between gap-2 text-left whitespace-nowrap border-0 outline-none select-none transition-colors cursor-pointer focus-visible:ring-2 focus-visible:ring-[#D92D43]/40 ${triggerStyleClasses.join(' ')}`;

    const labelSpan = document.createElement('span');
    labelSpan.className = 'truncate';
    trigger.appendChild(labelSpan);

    const chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    chevron.setAttribute('viewBox', '0 0 24 24');
    chevron.setAttribute('fill', 'none');
    chevron.setAttribute('stroke', 'currentColor');
    chevron.setAttribute('stroke-width', '2');
    chevron.setAttribute('stroke-linecap', 'round');
    chevron.setAttribute('stroke-linejoin', 'round');
    chevron.setAttribute('class', 'size-4 text-slate-400 shrink-0 pointer-events-none');
    chevron.innerHTML = '<path d="m6 9 6 6 6-6"/>';
    trigger.appendChild(chevron);
    wrap.appendChild(trigger);

    const menu = document.createElement('div');
    menu.setAttribute('data-cgv-select-menu', id);
    menu.setAttribute('data-owner-id', id);
    menu.className = `hidden fixed z-[70] max-h-64 overflow-y-auto rounded-xl border-0 p-1.5 shadow-2xl ${
      isDark ? 'bg-[#1B1D27] text-slate-100' : 'bg-white text-[#141620]'
    }`;
    document.body.appendChild(menu);

    const renderOptions = () => {
      const selectedOpt = sel.options[sel.selectedIndex] || sel.options[0];
      labelSpan.textContent = selectedOpt ? selectedOpt.text : '';
      menu.innerHTML = '';

      Array.from(sel.options).forEach((opt, idx) => {
        const isActive = idx === sel.selectedIndex;
        const item = document.createElement('button');
        item.type = 'button';
        item.className = `w-full flex items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-xs text-left transition-colors cursor-pointer ${
          isActive
            ? (isDark ? 'bg-[#242733] text-white font-semibold' : 'bg-[#FFF1F3] text-[#D92D43] font-semibold')
            : (isDark ? 'text-slate-300 hover:bg-[#242733] hover:text-white' : 'text-[#141620] hover:bg-[#F3F5F9]')
        }`;
        item.innerHTML = `<span class="truncate">${escapeHtml(opt.text)}</span>${
          isActive
            ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="size-3.5 shrink-0"><path d="M20 6 9 17l-5-5"/></svg>'
            : ''
        }`;

        item.addEventListener('click', (e) => {
          e.stopPropagation();
          const changed = sel.value !== opt.value;
          sel.value = opt.value;
          menu.classList.add('hidden');
          renderOptions();
          if (changed) {
            sel.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });

        menu.appendChild(item);
      });
    };

    const positionMenu = () => {
      const rect = trigger.getBoundingClientRect();
      menu.style.minWidth = `${Math.max(144, Math.round(rect.width))}px`;
      menu.style.left = `${Math.max(8, Math.round(rect.left))}px`;
      menu.classList.remove('hidden');
      const menuRect = menu.getBoundingClientRect();
      const spaceBelow = window.innerHeight - rect.bottom - 10;
      if (spaceBelow < Math.min(220, menuRect.height) && rect.top > spaceBelow) {
        menu.style.top = `${Math.max(8, Math.round(rect.top - menuRect.height - 6))}px`;
      } else {
        menu.style.top = `${Math.round(rect.bottom + 6)}px`;
      }
      if (rect.left + menuRect.width > window.innerWidth - 8) {
        menu.style.left = `${Math.max(8, Math.round(window.innerWidth - menuRect.width - 8))}px`;
      }
    };

    trigger.addEventListener('click', (e) => {
      e.stopPropagation();
      const willOpen = menu.classList.contains('hidden');
      closeAllMenus(willOpen ? id : null);
      if (willOpen) {
        renderOptions();
        positionMenu();
      } else {
        menu.classList.add('hidden');
      }
    });

    sel.addEventListener('change', () => renderOptions());
    renderOptions();
  });

  window.addEventListener('resize', () => closeAllMenus(), { passive: true });
};

document.addEventListener('DOMContentLoaded', () => {
  window.cgvEnhanceSelects();
});

// PayOS VietQR payment polling helper (sequential non-overlapping polls)
window.cgvStopPayosPoll = function () {
  window.__cgvPayosPollRunId = (window.__cgvPayosPollRunId || 0) + 1;
  if (window.__cgvPayosPollTimer) {
    clearTimeout(window.__cgvPayosPollTimer);
    window.__cgvPayosPollTimer = null;
  }
  if (window.__cgvPayosPollAbort) {
    try {
      window.__cgvPayosPollAbort.abort();
    } catch (_) {}
    window.__cgvPayosPollAbort = null;
  }
};

window.cgvStartPayosPoll = function (orderCode, statusUrlTemplate, onPaid, onStatus = null) {
  window.cgvStopPayosPoll();
  if (!orderCode || !statusUrlTemplate) return;

  const runId = window.__cgvPayosPollRunId;
  const url = statusUrlTemplate.replace('__ORDER__', encodeURIComponent(String(orderCode)));

  const tick = async () => {
    if (window.__cgvPayosPollRunId !== runId) return;

    const ctrl = new AbortController();
    window.__cgvPayosPollAbort = ctrl;
    const reqTimer = setTimeout(() => ctrl.abort(), 10000);
    let shouldContinue = true;

    try {
      const res = await fetch(url, {
        headers: { Accept: 'application/json' },
        signal: ctrl.signal,
      });
      const data = await res.json().catch(() => null);
      if (window.__cgvPayosPollRunId !== runId) return;

      if (data?.paid) {
        window.cgvStopPayosPoll();
        shouldContinue = false;
        if (typeof onPaid === 'function') {
          onPaid(data);
        }
        return;
      }

      if (data?.status === 'CANCELLED' || data?.status === 'EXPIRED') {
        window.cgvStopPayosPoll();
        shouldContinue = false;
        if (typeof onStatus === 'function') {
          onStatus(data);
        }
        return;
      }
    } catch (_) {
      // Ignore transient network/timeout errors during background poll and schedule next check
    } finally {
      clearTimeout(reqTimer);
      if (window.__cgvPayosPollAbort === ctrl) {
        window.__cgvPayosPollAbort = null;
      }
    }

    if (shouldContinue && window.__cgvPayosPollRunId === runId) {
      window.__cgvPayosPollTimer = setTimeout(tick, 3500);
    }
  };

  window.__cgvPayosPollTimer = setTimeout(tick, 3500);
};

window.cgvBindPayosWorkspace = function ({
  prefix,
  selectId,
  createUrl,
  statusUrlTemplate,
  waitingHint,
  onPaidMessage,
  buildPayload,
}) {
  const selectEl = document.getElementById(selectId);
  const panelEl = document.getElementById(`${prefix}-payos-panel`);
  const genBtn = document.getElementById(`${prefix}-payos-generate`);
  const resultEl = document.getElementById(`${prefix}-payos-result`);
  const hintEl = document.getElementById(`${prefix}-payos-hint`);
  let createAbort = null;

  selectEl?.addEventListener('change', () => {
    const isQr = selectEl.value === 'QR / Ví điện tử';
    panelEl?.classList.toggle('hidden', !isQr);
    if (!isQr) {
      if (createAbort) createAbort.abort();
      window.cgvStopPayosPoll();
    }
  });

  genBtn?.addEventListener('click', async () => {
    const payload = typeof buildPayload === 'function' ? buildPayload() : null;
    if (!payload) return;

    if (createAbort) createAbort.abort();
    createAbort = new AbortController();
    const defaultLabel = genBtn.dataset.defaultText || genBtn.textContent.trim();
    genBtn.dataset.defaultText = defaultLabel;
    genBtn.disabled = true;
    genBtn.textContent = 'Đang tạo QR...';
    if (hintEl) hintEl.textContent = 'Đang kết nối payOS để tạo mã VietQR...';

    try {
      const res = await window.cgvPostJson(createUrl, payload, {
        signal: createAbort.signal,
        timeoutMs: 30000,
      });
      if (res?.aborted) return;

      if (res?.ok && res.data) {
        resultEl?.classList.remove('hidden');
        document.getElementById(`${prefix}-payos-qr-svg`).innerHTML = res.data.qrSvg || '';
        document.getElementById(`${prefix}-payos-bank`).textContent = res.data.bankName || 'Ngân hàng payOS';
        document.getElementById(`${prefix}-payos-account`).textContent = `${res.data.accountNumber || ''} · ${res.data.accountName || ''}`;
        document.getElementById(`${prefix}-payos-desc`).textContent = `ND: ${res.data.description || ''}`;
        document.getElementById(`${prefix}-payos-link`).href = res.data.checkoutUrl || '#';
        if (hintEl && waitingHint) hintEl.textContent = waitingHint;
        window.cgvStartPayosPoll(
          res.data.orderCode,
          statusUrlTemplate,
          (done) => {
            window.cgvToast(onPaidMessage || 'Đã nhận chuyển khoản payOS!', 'success');
            if (done.redirectUrl) window.location.href = done.redirectUrl;
          },
          (st) => {
            if (hintEl) hintEl.textContent = st?.message || 'Mã VietQR đã hết hạn. Bấm "Tạo mã QR" để lấy mã mới.';
            window.cgvToast(st?.message || 'Mã VietQR đã hết hạn.', 'warning');
          }
        );
      } else {
        resultEl?.classList.add('hidden');
        const msg = res?.message || 'Chưa tạo được mã VietQR payOS.';
        if (hintEl) hintEl.textContent = msg;
        window.cgvToast(msg, 'warning');
      }
    } finally {
      genBtn.disabled = false;
      genBtn.textContent = defaultLabel;
    }
  });
};

// Toggle hiện / ẩn mật khẩu cho tất cả nút [data-password-toggle]
document.addEventListener('click', (e) => {
  const btn = e.target?.closest?.('[data-password-toggle]');
  if (!btn) return;

  const targetId = btn.getAttribute('data-password-toggle');
  const input = targetId
    ? document.getElementById(targetId)
    : btn.parentElement?.querySelector('input');
  if (!input) return;

  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.setAttribute('aria-pressed', show ? 'true' : 'false');
  btn.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
  btn.querySelector('[data-eye-open]')?.classList.toggle('hidden', show);
  btn.querySelector('[data-eye-closed]')?.classList.toggle('hidden', !show);
});
