// Measures a rendered page for comparing it with its design: every visible
// text, button, image, icon, border and line, keyed so the same element gets
// the same key in the design and in the BB page.
//
// Used by bbgen's compare.html (design and page in two same-origin frames),
// by the plugin's preview (?measure=1: the page measures itself) and by the
// Skill's client tool (the design, served locally).
//
// NBAIMeasure.settle(frame) then NBAIMeasure.fingerprint(frame, rootSelector),
// where frame is an iframe, or { contentDocument: document, contentWindow: window }
// for the page itself. fingerprint() returns { height, items }.
window.NBAIMeasure = (function () {
  // Entrance animations end where the visitor sees them: scroll through the
  // frame (scroll-triggered reveals: BB's waypoints, a design's observers),
  // play every animation and transition instantly, and mark BB's animated
  // nodes as played (BB adds the class after each node's delay).
  async function settle(frame) {
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    const st = doc.createElement('style');
    st.textContent = '*, *::before, *::after { animation-duration: 0s !important; animation-delay: 0s !important; transition-duration: 0s !important; transition-delay: 0s !important; }';
    doc.head.appendChild(st);
    // Observers in a same-origin frame intersect with the top window's
    // viewport, not the frame's: step by half of what is really visible.
    const step = Math.max(100, Math.min(win.innerHeight, window.innerHeight) / 2);
    for (let y = 0; y < doc.documentElement.scrollHeight; y += step) {
      win.scrollTo(0, y);
      await new Promise((r) => setTimeout(r, 30));
    }
    win.scrollTo(0, 0);
    doc.querySelectorAll('.fl-animation').forEach((el) => el.classList.add('fl-animated'));
    // Script-driven effects (counters counting up, typewriters) run on timers.
    await new Promise((r) => setTimeout(r, 1500));
  }

  // Text extent of an element's own text nodes (ignores block width).
  function inkBox(el, doc, nodes) {
    const range = doc.createRange();
    let box = null;
    (nodes || el.childNodes).forEach((n) => {
      if (n.nodeType !== 3 || !n.textContent.trim()) return;
      range.selectNodeContents(n);
      const r = range.getBoundingClientRect();
      if (!r.width) return;
      box = box ? {
        left: Math.min(box.left, r.left), top: Math.min(box.top, r.top),
        right: Math.max(box.right, r.right), bottom: Math.max(box.bottom, r.bottom),
      } : { left: r.left, top: r.top, right: r.right, bottom: r.bottom };
    });
    return box;
  }

  function ownText(el, nodes) {
    let t = '';
    (nodes || el.childNodes).forEach((n) => { if (n.nodeType === 3) t += n.textContent; });
    // WordPress curls quotes and dashes in content (wptexturize): compare
    // texts as if both sides were straight.
    return t.replace(/\s+/g, ' ').replace(/[\u2018\u2019\u201b\u2032]/g, "'").replace(/[\u201c\u201d\u201f\u2033]/g, '"').replace(/\u2026/g, '...').replace(/\u2013/g, '-').replace(/\u00a0/g, ' ').trim();
  }

  // A <p> with <br><br> inside: WordPress (wpautop, rich text) always
  // splits it into paragraphs, so both sides are compared in those parts.
  function wpautopParts(el) {
    if (el.tagName !== 'P') return null;
    const parts = [[]];
    let brs = 0;
    el.childNodes.forEach((n) => {
      if (n.nodeType === 1 && n.tagName === 'BR') { brs++; return; }
      if (n.nodeType === 3 && !n.textContent.trim()) return;
      if (brs >= 2 && parts[parts.length - 1].length) parts.push([]);
      brs = 0;
      parts[parts.length - 1].push(n);
    });
    return parts.length > 1 ? parts : null;
  }

  // The radius as drawn: % of the box, and never more than half its
  // shorter side (50% and 9999px are the same circle).
  function radiusOf(cs, r) {
    const v = cs.borderTopLeftRadius.split(' ')[0];
    const half = Math.min(r.width, r.height) / 2;
    const px = v.endsWith('%') ? parseFloat(v) / 100 * Math.min(r.width, r.height) : parseFloat(v) || 0;
    return Math.round(Math.min(px, half)) + 'px';
  }

  // An image's corners as seen: its own radius, or that of a wrapper of the
  // same size that clips it (overflow hidden), the usual way designs round photos.
  function imgRadius(el, cs, r) {
    const own = radiusOf(cs, r);
    if (own !== '0px') return own;
    for (let p = el.parentElement, i = 0; p && i < 3; p = p.parentElement, i++) {
      const pcs = el.ownerDocument.defaultView.getComputedStyle(p);
      const pr = p.getBoundingClientRect();
      if (Math.abs(pr.width - r.width) > 2 || Math.abs(pr.height - r.height) > 2) break;
      if (pcs.overflow !== 'visible' && radiusOf(pcs, pr) !== '0px') return radiusOf(pcs, pr);
    }
    return own;
  }

  function fontOf(cs) {
    return `${cs.fontFamily.split(',')[0].replace(/["']/g, '').trim()} ${cs.fontWeight} ${cs.fontSize}/${cs.lineHeight === 'normal' ? 'normal' : Math.round(parseFloat(cs.lineHeight) * 10) / 10 + 'px'}`;
  }

  function rgbToHex(c) {
    const m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?/);
    if (!m) return c;
    const hex = '#' + [m[1], m[2], m[3]].map((v) => (+v).toString(16).padStart(2, '0')).join('');
    return m[4] !== undefined && +m[4] < 1 ? `${hex}/${m[4]}` : hex;
  }

  // Elements keyed so the same thing in both pages gets the same key.
  function fingerprint(frame, rootSel) {
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    const root = doc.querySelector(rootSel);
    if (!root) return { error: `root ${rootSel} not found` };
    const base = root.getBoundingClientRect();
    const items = {};
    const seen = {};
    const add = (key, data) => {
      seen[key] = (seen[key] || 0) + 1;
      items[seen[key] > 1 ? `${key} #${seen[key]}` : key] = data;
    };
    const rel = (b) => [b.left - base.left, b.top - base.top, b.right - b.left, b.bottom - b.top].map((v) => Math.round(v));

    // Seen by a viewer: not inside a hidden ancestor or a closed <details>,
    // not screen-reader-only (1px clip), not scrolled out of an overflow
    // box (slider clones).
    const visible = (el) => {
      if (el.checkVisibility && !el.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true })) return false;
      const r = el.getBoundingClientRect();
      if (r.width <= 1 && r.height <= 1) return false;
      for (let a = el.parentElement; a && a !== doc.body; a = a.parentElement) {
        const acs = win.getComputedStyle(a);
        if (acs.overflowX === 'visible' && acs.overflowY === 'visible') continue;
        const ar = a.getBoundingClientRect();
        if (r.right <= ar.left || r.left >= ar.right || r.bottom <= ar.top || r.top >= ar.bottom) return false;
      }
      return true;
    };

    // Borders and lines (dividers, card outlines, accordion separators):
    // all four sides alike = one "border" with the element's box; otherwise
    // one "hline"/"vline" per drawn side, its box the line itself.
    const borders = (el, cs) => {
      const r = el.getBoundingClientRect();
      const sides = {};
      for (const side of ['top', 'right', 'bottom', 'left']) {
        const w = parseFloat(cs.getPropertyValue(`border-${side}-width`));
        const style = cs.getPropertyValue(`border-${side}-style`);
        const color = cs.getPropertyValue(`border-${side}-color`);
        if (w >= 0.5 && style !== 'none' && style !== 'hidden' && !/rgba\([^)]*,\s*0\)|transparent/.test(color)) {
          sides[side] = `${Math.round(w * 10) / 10}px ${style} ${rgbToHex(color)}`;
        }
      }
      const drawn = Object.keys(sides);
      if (!drawn.length) return;
      if (drawn.length === 4 && new Set(Object.values(sides)).size === 1) {
        add('border', { box: rel(r), line: sides.top, radius: radiusOf(cs, r) });
        return;
      }
      for (const side of drawn) {
        const w = Math.max(1, parseFloat(cs.getPropertyValue(`border-${side}-width`)));
        const box = side === 'top' ? { left: r.left, top: r.top, right: r.right, bottom: r.top + w }
          : side === 'bottom' ? { left: r.left, top: r.bottom - w, right: r.right, bottom: r.bottom }
          : side === 'left' ? { left: r.left, top: r.top, right: r.left + w, bottom: r.bottom }
          : { left: r.right - w, top: r.top, right: r.right, bottom: r.bottom };
        // Keyed by direction: a divider drawn as one item's bottom or the next one's top is the same line.
        add(side === 'top' || side === 'bottom' ? 'hline' : 'vline', { box: rel(box), line: sides[side] });
      }
    };

    root.querySelectorAll('*').forEach((el) => {
      const cs = win.getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0') return;
      if (!visible(el)) return;
      borders(el, cs);
      if (el.tagName === 'IMG') {
        const r = el.getBoundingClientRect();
        if (r.width) add('img ' + (el.currentSrc || el.src).split('/').pop().replace(/-\d+x\d+(?=\.)/, ''), { box: rel(r), radius: imgRadius(el, cs, r) });
        return;
      }
      // Inline SVG icons (designs often use them where BB has Font Awesome):
      // icon-sized only, so logos and illustrations are not counted.
      if (el.tagName.toLowerCase() === 'svg' && !el.closest('i')) {
        const r = el.getBoundingClientRect();
        if (r.width <= 64 && r.height <= 64) {
          const box = rel(r);
          box[2] = 0;
          // Its color is the paint of its first shape (fill, or stroke for line icons).
          const shape = el.querySelector('path, circle, rect, polygon, line, polyline, ellipse') || el;
          const scs = win.getComputedStyle(shape);
          const paint = scs.fill && scs.fill !== 'none' ? scs.fill : scs.stroke;
          add('icon svg', { box, size: Math.round(r.height) + 'px', color: rgbToHex(/^rgb/.test(paint) ? paint : cs.color) });
        }
        return;
      }
      if (el.tagName === 'I' && /\bfa-/.test(el.className)) {
        const r = el.getBoundingClientRect();
        // Only the glyph matters: an <i> can be inline (glyph wide) or block
        // (container wide), so its width is not compared.
        const box = rel(r);
        box[2] = 0;
        add('icon ' + (el.className.match(/fa-(?!solid|regular|brands)[a-z-]+/) || [el.className])[0], { box, size: cs.fontSize, color: rgbToHex(cs.color) });
        return;
      }
      const parts = wpautopParts(el);
      if (parts) {
        parts.forEach((nodes) => {
          const text = ownText(el, nodes);
          const ink = text && inkBox(el, doc, nodes);
          if (ink) add(text.slice(0, 40), { ink: rel(ink), font: fontOf(cs), color: rgbToHex(cs.color) });
        });
        return;
      }
      const text = ownText(el);
      if (!text) return;
      const ink = inkBox(el, doc);
      if (!ink) return;
      // Text moved off the page (text-indent: -9999px on slider pager digits).
      if (ink.right <= 0 || ink.left >= doc.documentElement.clientWidth) return;
      // A button's box is its link, wherever the text sits inside it.
      const link = el.closest('a');
      const btn = link && (link.classList.contains('fl-button') || win.getComputedStyle(link).display.includes('block')) ? link : null;
      const data = {
        ink: rel(ink),
        font: fontOf(cs),
        color: rgbToHex(cs.color),
      };
      if (btn) {
        const bcs = win.getComputedStyle(btn);
        data.box = rel(btn.getBoundingClientRect());
        data.bg = rgbToHex(bcs.backgroundColor);
        data.radius = radiusOf(bcs, btn.getBoundingClientRect());
      }
      add(text.slice(0, 40), data);
    });
    return { height: Math.round(base.height), items };
  }


  return { settle, fingerprint };
})();
