(function () {
  const FOCUSABLE = 'a[href], area[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), iframe, [contenteditable="true"], [tabindex]:not([tabindex="-1"])';
  const openStack = [];
  let previousBodyOverflow = '';

  const findPanel = (name) => Array.from(document.querySelectorAll('[data-popup-panel]'))
    .find((candidate) => candidate.getAttribute('data-popup-panel') === name);

  const focusableIn = (panel) => Array.from(panel.querySelectorAll(FOCUSABLE))
    .filter((element) => element.offsetWidth || element.offsetHeight || element.getClientRects().length);

  const emit = (panel, type) => {
    panel.dispatchEvent(new CustomEvent(`popup-panels:${type}`, { bubbles: true, detail: { target: panel.getAttribute('data-popup-panel') } }));
  };

  const openPanel = (panel, trigger) => {
    if (openStack.some((entry) => entry.panel === panel)) {
      return;
    }

    if (!openStack.length) {
      previousBodyOverflow = document.body.style.overflow || '';
      document.body.style.overflow = 'hidden';
    }

    openStack.push({ panel, returnFocus: trigger || document.activeElement });
    panel.classList.add('is-open');
    panel.setAttribute('aria-hidden', 'false');

    const dialog = panel.querySelector('[role="dialog"]') || panel;
    const initial = panel.querySelector('[data-popup-close]:not([aria-hidden="true"])') || focusableIn(dialog)[0] || dialog;
    if (initial === dialog && !dialog.hasAttribute('tabindex')) {
      dialog.setAttribute('tabindex', '-1');
    }
    // Wait one frame so the panel is visible before focusing.
    window.requestAnimationFrame(() => initial.focus({ preventScroll: true }));
    emit(panel, 'open');
  };

  const closePanel = (panel) => {
    const index = openStack.findIndex((entry) => entry.panel === panel);
    if (index === -1) {
      return;
    }

    const [entry] = openStack.splice(index, 1);
    panel.classList.remove('is-open');
    panel.setAttribute('aria-hidden', 'true');

    if (!openStack.length) {
      document.body.style.overflow = previousBodyOverflow;
    }

    if (entry.returnFocus && typeof entry.returnFocus.focus === 'function' && document.contains(entry.returnFocus)) {
      entry.returnFocus.focus({ preventScroll: true });
    }
    emit(panel, 'close');
  };

  document.addEventListener('click', (event) => {
    const closeControl = event.target.closest('[data-popup-close]');
    if (closeControl) {
      const panel = closeControl.closest('[data-popup-panel]');
      if (panel) {
        event.preventDefault();
        closePanel(panel);
      }
      return;
    }

    const trigger = event.target.closest('[data-popup-target], a[href^="#"]');
    if (!trigger) {
      return;
    }

    let targetName = trigger.getAttribute('data-popup-target') || '';
    const href = trigger.getAttribute('href') || '';
    if (!targetName && href.startsWith('#')) {
      try {
        targetName = decodeURIComponent(href.slice(1));
      } catch (error) {
        targetName = href.slice(1);
      }
    }

    if (!targetName) {
      return;
    }

    // Section links inside popup content stay inside that popup, even when other popups reuse the id.
    const current = trigger.closest('[data-popup-panel]');
    const section = current && !trigger.hasAttribute('data-popup-target')
      ? current.querySelector(`[id="${CSS.escape(targetName)}"]`)
      : null;
    if (section) {
      event.preventDefault();
      section.scrollIntoView({ block: 'start' });
      return;
    }

    const panel = findPanel(targetName);
    if (!panel) {
      return;
    }

    event.preventDefault();
    openPanel(panel, trigger);
  });

  document.addEventListener('keydown', (event) => {
    const top = openStack[openStack.length - 1];
    if (!top) {
      return;
    }

    if (event.key === 'Escape') {
      event.preventDefault();
      closePanel(top.panel);
      return;
    }

    if (event.key !== 'Tab') {
      return;
    }

    const dialog = top.panel.querySelector('[role="dialog"]') || top.panel;
    const focusable = focusableIn(dialog);
    if (!focusable.length) {
      event.preventDefault();
      dialog.focus();
      return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!dialog.contains(document.activeElement)) {
      event.preventDefault();
      first.focus();
    } else if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  window.PopupPanels = {
    open: (name) => {
      const panel = findPanel(name);
      if (panel) {
        openPanel(panel, document.activeElement);
      }
    },
    close: (name) => {
      const panel = name ? findPanel(name) : openStack[openStack.length - 1]?.panel;
      if (panel) {
        closePanel(panel);
      }
    },
  };
}());
