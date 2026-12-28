// Text cut: window.__extractTextLimit chars (default 80); 0 = the full text.
function textLimit() {
  const k = window.__extractTextLimit;
  return typeof k === 'number' && !Number.isNaN(k) ? k : 80;
}

// Extracts what a design needs to be rebuilt in BB: for each visible element
// with its own box or text, the box (x, y, w, h) and the computed styles that
// map to BB settings. Run in the browser on the design page; returns JSON.
//
// Usage (Claude in Chrome javascript tool): paste this file, then
//   extractDesign({ root: 'body', maxDepth: 12 })
(function () {
  const PX = (v) => (v === '0px' ? '0' : v);

  function boxSides(cs, prop) {
    const s = ['top', 'right', 'bottom', 'left'].map((d) => PX(cs.getPropertyValue(`${prop}-${d}`)));
    if (s.every((v) => v === s[0])) return s[0];
    if (s[0] === s[2] && s[1] === s[3]) return `${s[0]} ${s[1]}`;
    return s.join(' ');
  }

  function bg(cs) {
    const out = {};
    if (cs.backgroundImage && cs.backgroundImage !== 'none') out.image = cs.backgroundImage;
    if (cs.backgroundColor && cs.backgroundColor !== 'rgba(0, 0, 0, 0)') out.color = cs.backgroundColor;
    if (out.image && cs.backgroundSize !== 'auto') out.size = cs.backgroundSize;
    return Object.keys(out).length ? out : undefined;
  }

  function ownText(el) {
    let t = '';
    el.childNodes.forEach((n) => { if (n.nodeType === 3) t += n.textContent; });
    t = t.replace(/\s+/g, ' ').trim();
    return t || undefined;
  }

  function describe(el, depth, maxDepth) {
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden') return null;
    const r = el.getBoundingClientRect();
    const node = {
      tag: el.tagName.toLowerCase(),
      cls: el.className && typeof el.className === 'string' ? el.className : undefined,
      box: [Math.round(r.left), Math.round(r.top + window.scrollY), Math.round(r.width), Math.round(r.height)],
    };
    const text = ownText(el);
    if (text) {
      node.text = textLimit() ? text.slice(0, Math.max(textLimit(), 200)) : text;
      node.font = {
        family: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
        size: cs.fontSize, weight: cs.fontWeight, line_height: cs.lineHeight,
        letter_spacing: cs.letterSpacing !== 'normal' ? cs.letterSpacing : undefined,
        align: cs.textAlign, transform: cs.textTransform !== 'none' ? cs.textTransform : undefined,
      };
      node.color = cs.color;
    }
    const padding = boxSides(cs, 'padding');
    const margin = boxSides(cs, 'margin');
    if (padding !== '0') node.padding = padding;
    if (margin !== '0') node.margin = margin;
    const b = bg(cs);
    if (b) node.bg = b;
    if (cs.borderTopLeftRadius !== '0px') node.radius = cs.borderRadius;
    if (cs.borderTopStyle !== 'none' && cs.borderTopWidth !== '0px') node.border = `${cs.borderTopWidth} ${cs.borderTopStyle} ${cs.borderTopColor}`;
    if (cs.boxShadow !== 'none') node.shadow = cs.boxShadow;
    if (cs.display.includes('flex')) node.flex = { dir: cs.flexDirection, justify: cs.justifyContent, align: cs.alignItems, gap: cs.gap };
    if (cs.maxWidth !== 'none') node.max_width = cs.maxWidth;
    if (el.tagName === 'IMG') node.src = el.currentSrc || el.src;
    if (el.tagName === 'A') node.href = el.getAttribute('href');
    if (el.tagName === 'I' && el.className) node.icon = el.className;
    // Entrance animations: a CSS animation, or a scroll-reveal library's
    // attributes (AOS: data-aos, data-aos-duration/-delay in ms).
    if (cs.animationName && cs.animationName !== 'none') node.anim = `${cs.animationName} ${cs.animationDuration} ${cs.animationDelay}`;
    else if (el.dataset && el.dataset.aos) node.anim = `aos:${el.dataset.aos} ${(el.dataset.aosDuration || 400) / 1000}s ${(el.dataset.aosDelay || 0) / 1000}s`;

    if (depth < maxDepth) {
      const kids = [...el.children].map((c) => describe(c, depth + 1, maxDepth)).filter(Boolean);
      if (kids.length) node.children = kids;
    }
    return node;
  }

  // One line per element, indented by depth: compact enough to read whole.
  window.extractDesignLines = function (opts = {}) {
    const lines = [];
    const walk = (n, depth) => {
      const parts = [`${'  '.repeat(depth)}${n.tag}`, `[${n.box.join(',')}]`];
      for (const k of ['padding', 'margin', 'radius', 'border', 'shadow', 'max_width', 'icon', 'src', 'href', 'anim']) {
        if (n[k]) parts.push(`${k}=${n[k]}`);
      }
      if (n.bg) parts.push(`bg=${[n.bg.color, n.bg.image].filter(Boolean).join(' ')}`);
      if (n.flex) parts.push(`flex(${n.flex.dir},${n.flex.justify},${n.flex.align},gap ${n.flex.gap})`);
      if (n.text) {
        const f = n.font;
        parts.push(`font=${f.family} ${f.weight} ${f.size}/${f.line_height}${f.letter_spacing ? ' ls ' + f.letter_spacing : ''}${f.transform ? ' ' + f.transform : ''} align=${f.align} color=${n.color}`);
        parts.push(`"${textLimit() ? n.text.slice(0, textLimit()) : n.text}"`);
      }
      lines.push(parts.join(' '));
      (n.children || []).forEach((c) => walk(c, depth + 1));
    };
    const d = window.extractDesign(opts);
    walk(d.tree, 0);
    const palette = window.designPalette();
    return `viewport ${d.viewport.join('x')}, page height ${d.page_height}\n`
      + (palette.length ? `palette ${palette.map((p) => `${p.name}=${p.color}`).join(' ')}\n` : '')
      + lines.join('\n');
  };

  // The design's color variables: custom properties set on :root/html whose
  // value is a color (a design's palette, a candidate for BB global colors).
  window.designPalette = function () {
    const names = new Set();
    for (const sheet of document.styleSheets) {
      let rules;
      try { rules = sheet.cssRules; } catch (e) { continue; }
      for (const r of rules || []) {
        if (r.style && /^(:root|html)$/.test((r.selectorText || '').trim())) {
          for (const prop of r.style) if (prop.startsWith('--') && !prop.startsWith('--wp')) names.add(prop);
        }
      }
    }
    const out = [];
    const probe = document.createElement('span');
    document.body.appendChild(probe);
    for (const name of names) {
      const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
      probe.style.color = '';
      probe.style.color = value;
      if (!value || !probe.style.color) continue;
      const rgb = getComputedStyle(probe).color.match(/\d+(\.\d+)?/g).map(Number);
      const hex = '#' + rgb.slice(0, 3).map((v) => v.toString(16).padStart(2, '0')).join('');
      out.push({ name, color: rgb.length > 3 && rgb[3] < 1 ? `${hex}/${rgb[3]}` : hex });
    }
    probe.remove();
    return out;
  };

  // Visual fingerprint for comparing a design with its BB rebuild: each text
  // element and image with its box relative to `root`, font and color.
  // Compact: "key|x,y,w,h|font|color" lines.
  window.fingerprint = function (root = 'body') {
    const base = document.querySelector(root).getBoundingClientRect();
    const out = [];
    document.querySelectorAll(`${root} *`).forEach((el) => {
      const cs = getComputedStyle(el);
      if (cs.display === 'none') return;
      const r = el.getBoundingClientRect();
      if (!r.width || !r.height) return;
      const box = [r.left - base.left, r.top - base.top, r.width, r.height].map(Math.round).join(',');
      if (el.tagName === 'IMG') {
        out.push(`img:${(el.currentSrc || el.src).split('/').pop().split('-')[0] + '-' + (el.currentSrc || el.src).split('/').pop().split('-')[1]}|${box}|radius ${cs.borderTopLeftRadius}|${cs.boxShadow}`);
        return;
      }
      if (el.tagName === 'I' && el.className) {
        out.push(`icon:${el.className.match(/fa-[a-z]+$/) || el.className}|${box}|${cs.fontSize}|${cs.color}`);
        return;
      }
      const t = ownText(el);
      if (!t) return;
      out.push(`${t.slice(0, 24)}|${box}|${cs.fontFamily.split(',')[0].replace(/"/g, '')} ${cs.fontWeight} ${cs.fontSize}/${cs.lineHeight}|${cs.color}`);
    });
    return out.join('\n');
  };

  window.extractDesign = function ({ root = 'body', maxDepth = 12 } = {}) {
    const el = document.querySelector(root);
    return {
      viewport: [window.innerWidth, window.innerHeight],
      page_height: document.documentElement.scrollHeight,
      tree: describe(el, 0, maxDepth),
    };
  };
})();
