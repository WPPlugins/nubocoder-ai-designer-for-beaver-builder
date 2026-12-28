// A design digest: what extract-design.js reports, made short enough to read
// whole. Text styles become a table (T1, T2…), colors use the design's own
// palette names, SVG insides and plain wrappers are dropped, repeated siblings
// (cards, list items) are one line with their texts, and the phone width's
// changes are inline as @sm{…} on the same line.
//
// In the design's window: const a = digestCollect(opts); (resize to the phone
// width) const b = digestCollect(opts); digestText(a, b).
(function () {
  const PX = (v) => (v === '0px' ? '0' : v);
  const sides = (cs, prop, suffix = '') => {
    const s = ['top', 'right', 'bottom', 'left'].map((d) => PX(cs.getPropertyValue(`${prop}-${d}${suffix}`)));
    if (s.every((v) => v === s[0])) return s[0];
    if (s[0] === s[2] && s[1] === s[3]) return `${s[0]} ${s[1]}`;
    return s.join(' ');
  };
  const hex = (c) => {
    const m = (c || '').match(/rgba?\(([^)]+)\)/);
    if (!m) return c;
    const v = m[1].split(/[ ,/]+/).filter(Boolean).map(Number);
    const h = '#' + v.slice(0, 3).map((n) => Math.round(n).toString(16).padStart(2, '0')).join('');
    return v.length > 3 && v[3] < 1 ? `${h}/${+v[3].toFixed(2)}` : h;
  };
  // 45.4100px → 45.41px; "1px solid rgba(0,0,0,0)" → "1px solid transparent".
  const rnd = (s) => String(s).replace(/(-?\d+\.\d+)px/g, (m, n) => `${+(+n).toFixed(2)}px`);
  const ratio = (cs) => {
    const lh = parseFloat(cs.lineHeight);
    return isNaN(lh) ? cs.lineHeight : +(lh / parseFloat(cs.fontSize)).toFixed(2);
  };
  // A transform as people write it: none when it does nothing, else rotate/scale/translate.
  const transform = (v) => {
    const m = v.match(/^matrix\(([^)]+)\)$/);
    if (!m) return v === 'none' ? '' : v;
    const [a, b, c, d, x, y] = m[1].split(',').map(Number);
    const out = [];
    const rot = Math.round(Math.atan2(b, a) * 1800 / Math.PI) / 10;
    const sc = Math.round(Math.hypot(a, b) * 100) / 100;
    if (rot) out.push(`rotate(${rot}deg)`);
    if (sc !== 1) out.push(`scale(${sc})`);
    if (Math.round(x) || Math.round(y)) out.push(`translate(${Math.round(x)}px,${Math.round(y)}px)`);
    return out.join(' ');
  };
  const ownText = (el) => {
    let t = '';
    el.childNodes.forEach((n) => { if (n.nodeType === 3) t += n.textContent; });
    return t.replace(/\s+/g, ' ').trim();
  };
  const pseudo = (el, which) => {
    const c = getComputedStyle(el, which).content;
    return c && c !== 'none' && c !== 'normal' && c !== '""' && c !== '" "' ? c : '';
  };
  const tracks = (v) => {
    if (!v || v === 'none') return '';
    const t = v.split(/\s+(?![^(]*\))/);
    return t.every((x) => x === t[0]) ? `${t.length}×${t[0]}` : v;
  };

  // One element's own look; null when it isn't rendered.
  function look(el) {
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden') return null;
    const r = el.getBoundingClientRect();
    const o = { box: [r.left, r.top + window.scrollY, r.width, r.height].map(Math.round) };
    // Preformatted text split into spans (code with highlighted tokens):
    // the whole text, line breaks kept as ⏎, and the token colors.
    const code = cs.whiteSpace.startsWith('pre') && el.children.length > 0 && !el.querySelector('div,p,pre');
    const text = code ? el.textContent.replace(/\n$/, '').replace(/\n/g, '⏎') : ownText(el);
    if (code) {
      o.code = true;
      const colors = [];
      el.querySelectorAll('*').forEach((c) => { const h = hex(getComputedStyle(c).color); if (!colors.includes(h)) colors.push(h); });
      if (colors.length) o.tokens = colors.join(' ');
    }
    if (text) {
      o.text = text;
      // A <pre><code>: the text is drawn in the <code>'s font (often the browser's monospace).
      const inner = code && el.children.length === 1 && el.children[0].tagName === 'CODE' ? getComputedStyle(el.children[0]) : cs;
      o.style = rnd(`${inner.fontFamily.split(',')[0].replace(/["']/g, '').trim()} ${inner.fontWeight} ${inner.fontSize}/${ratio(inner)}`
        + (inner.letterSpacing !== 'normal' ? ` ls ${inner.letterSpacing}` : ''))
        + (inner.textTransform !== 'none' ? ` ${inner.textTransform}` : '')
        + (inner.fontStyle === 'italic' ? ' italic' : '')
        + ` ${hex(inner.color)}`;
      if (!/^(start|left)$/.test(cs.textAlign)) o.align = cs.textAlign;
      const wrap = cs.textWrapStyle || cs.textWrap;
      if (wrap && /balance|pretty/.test(wrap)) o.wrap = wrap.replace('wrap ', '');
    }
    const pad = sides(cs, 'padding');
    const mar = sides(cs, 'margin');
    if (pad !== '0') o.pad = rnd(pad);
    if (mar !== '0') o.mar = rnd(mar);
    if (cs.backgroundColor !== 'rgba(0, 0, 0, 0)') o.bg = hex(cs.backgroundColor);
    if (cs.backgroundImage !== 'none') o.bgimg = cs.backgroundImage.replace(/url\("?[^")]*\/([^/")]+)"?\)/g, 'url($1)');
    if (cs.borderTopLeftRadius !== '0px' || cs.borderBottomRightRadius !== '0px') o.radius = cs.borderRadius;
    const bs = ['top', 'right', 'bottom', 'left'].filter((d) => cs.getPropertyValue(`border-${d}-style`) !== 'none' && cs.getPropertyValue(`border-${d}-width`) !== '0px');
    if (bs.length) {
      // As the IR writes it: one width, or the four widths in CSS order when not all sides have one.
      const d = bs[0];
      const width = bs.length === 4 ? cs.getPropertyValue(`border-${d}-width`)
        : ['top', 'right', 'bottom', 'left'].map((s) => (bs.includes(s) ? cs.getPropertyValue(`border-${s}-width`) : '0')).join(' ');
      o.border = `${width} ${cs.getPropertyValue(`border-${d}-style`)} ${hex(cs.getPropertyValue(`border-${d}-color`))}`.replace(/#[0-9a-f]{6}\/0$/, 'transparent');
    }
    if (cs.boxShadow !== 'none') o.shadow = cs.boxShadow.replace(/rgba?\([^)]+\)/g, hex);
    if (cs.display.includes('flex')) o.flex = `${cs.flexDirection}${cs.flexWrap === 'wrap' ? ' wrap' : ''},${cs.justifyContent},${cs.alignItems},gap ${cs.gap}`;
    if (cs.display.includes('grid')) o.grid = rnd(`${tracks(cs.gridTemplateColumns)},gap ${cs.gap}`);
    if (cs.maxWidth !== 'none') o.maxw = rnd(cs.maxWidth);
    if (cs.position === 'absolute' || cs.position === 'fixed' || cs.position === 'sticky') o.pos = cs.position;
    const tf = transform(cs.transform);
    if (tf) o.transform = tf;
    if (cs.clipPath !== 'none') o.clip = cs.clipPath;
    if (cs.opacity !== '1') o.opacity = cs.opacity;
    if (cs.animationName && cs.animationName !== 'none') o.anim = `${cs.animationName} ${cs.animationDuration} ${cs.animationDelay}${cs.animationIterationCount === 'infinite' ? ' loop' : ''}`;
    else if (el.dataset && el.dataset.aos) o.anim = `aos:${el.dataset.aos} ${(el.dataset.aosDuration || 400) / 1000}s ${(el.dataset.aosDelay || 0) / 1000}s`;
    const before = pseudo(el, '::before');
    const after = pseudo(el, '::after');
    if (before) o.before = before.slice(0, 20);
    if (after) o.after = after.slice(0, 20);
    if (el.tagName === 'IMG') o.src = (el.currentSrc || el.src).split('/').pop().split('?')[0];
    if (el.tagName === 'A') o.href = el.getAttribute('href');
    // Flows in its parent's line of text (it sits beside the text when there's room).
    if (/^inline(-block)?$/.test(cs.display) && el.parentElement && ownText(el.parentElement)) o.inline = cs.display;
    if (el.tagName === 'I' && el.className) o.icon = el.className;
    return o;
  }

  // The tree at the current width, each node keyed by its element.
  window.digestCollect = function ({ root = 'body', maxDepth = 14 } = {}) {
    const byEl = new Map();
    const walk = (el, depth) => {
      const o = look(el);
      if (!o) return null;
      const id = el.id ? `#${el.id}` : '';
      const cls = typeof el.className === 'string' && el.className.trim() ? '.' + el.className.trim().split(/\s+/)[0] : '';
      o.tag = el.tagName.toLowerCase() + id + cls;
      byEl.set(el, o);
      if (el.tagName !== 'svg' && !o.code && depth < maxDepth) {
        o.kids = [...el.children].map((c) => walk(c, depth + 1)).filter(Boolean);
      }
      if (el.tagName === 'svg') o.svg = hex(getComputedStyle(el).color);
      return o;
    };
    const tree = walk(document.querySelector(root), 0);
    // A mirrored copy (mirror.py) makes animations instant so it is measured
    // in its final state: read the real duration and delay without that rule.
    const instant = [...document.querySelectorAll('style')].filter((s) => s.textContent.includes('animation-duration: 0s !important'));
    if (instant.length) {
      instant.forEach((s) => { s.sheet.disabled = true; });
      byEl.forEach((o, el) => {
        if (o.anim && !o.anim.startsWith('aos:')) {
          const cs = getComputedStyle(el);
          o.anim = `${cs.animationName} ${cs.animationDuration} ${cs.animationDelay}${cs.animationIterationCount === 'infinite' ? ' loop' : ''}`;
        }
      });
      instant.forEach((s) => { s.sheet.disabled = false; });
    }
    // The content's height (the frame may be taller than the page).
    const height = Math.round(document.body.getBoundingClientRect().bottom + window.scrollY + parseFloat(getComputedStyle(document.body).marginBottom));
    return { width: window.innerWidth, height, tree, byEl };
  };

  window.digestText = function (a, b, palette = []) {
    const names = new Map(palette.map((p) => [p.color, p.name.replace(/^--/, '')]));
    const col = (s) => s.replace(/#[0-9a-f]{6}(\/[\d.]+)?/g, (h) => names.get(h) || h);
    const styles = new Map();
    const count = (n) => {
      if (n.style) styles.set(n.style, (styles.get(n.style) || 0) + 1);
      (n.kids || []).forEach(count);
    };
    count(a.tree);
    const ids = new Map([...styles.entries()].sort((x, y) => y[1] - x[1]).map(([s], i) => [s, `T${i + 1}`]));
    const phone = new Map();
    if (b) b.byEl.forEach((o, el) => phone.set(a.byEl.get(el), o));

    const KEYS = ['inline', 'pad', 'mar', 'bg', 'bgimg', 'radius', 'border', 'shadow', 'flex', 'grid', 'maxw', 'pos', 'transform', 'clip', 'opacity', 'anim', 'before', 'after', 'wrap', 'align', 'src', 'href', 'icon', 'tokens'];
    const SM = ['pad', 'mar', 'flex', 'grid', 'maxw', 'pos', 'transform', 'align', 'bg'];
    const plain = (n) => !n.text && !n.svg && KEYS.every((k) => !n[k]);
    const own = (n) => {
      const p = [];
      for (const k of KEYS) if (n[k]) p.push(`${k}=${n[k]}`);
      if (n.svg) p.push(`svg ${n.svg}`);
      if (n.style) p.push(ids.get(n.style));
      return p;
    };
    const smOf = (n, hidden) => {
      const s = phone.get(n);
      if (!b || hidden) return '';
      if (!s) return ' @sm{hidden}';
      const d = [];
      if (s.style && s.style !== n.style) d.push(ids.get(s.style) || s.style.replace(/ (#[0-9a-f]{6}\S*)$/, (m, c) => (n.style.endsWith(c) ? '' : m)));
      for (const k of SM) if ((s[k] || '') !== (n[k] || '')) d.push(`${k}=${s[k] || 'none'}`);
      return d.length ? ` @sm{${d.join(' ')}}` : '';
    };
    // Same structure and look, whatever the texts, sizes and positions.
    const sig = (n) => [n.tag, ...own(n).filter((x) => !/^(src|href|icon|anim)=/.test(x)), '(', ...(n.kids || []).map(sig), ')'].join(' ');
    const texts = (n) => (n.text ? [n.text] : []).concat(...(n.kids || []).map(texts));
    const lim = (t, k = 60) => (t.length > k ? t.slice(0, k - 1) + '…' : t);

    const lines = [];
    const print = (n, depth, hidden) => {
      // Plain wrappers with one child add nothing: print the child in their place.
      if (plain(n) && (n.kids || []).length === 1 && !smOf(n, hidden)) return print(n.kids[0], depth, hidden);
      if (plain(n) && !(n.kids || []).length) return;
      const parts = [n.tag, `[${n.box.join(',')}]`, ...own(n)].join(' ');
      lines.push(col(`${'  '.repeat(depth)}${parts}${smOf(n, hidden)}${n.text ? ` "${textLimit() && !n.code ? lim(n.text, textLimit()) : n.text}"` : ''}`));
      hidden = hidden || (b && !phone.get(n));
      const kids = n.kids || [];
      for (let i = 0; i < kids.length; i++) {
        let j = i + 1;
        while (j < kids.length && sig(kids[j]) === sig(kids[i])) j++;
        print(kids[i], depth + 1, hidden);
        if (j - i > 1) {
          const rest = kids.slice(i + 1, j);
          lines.push(`${'  '.repeat(depth + 1)}×${rest.length} more like it at ${rest.map((k) => `[${k.box[0]},${k.box[1]}]`).join(' ')}: `
            + rest.map((k) => texts(k).map((t) => `"${textLimit() ? lim(t, Math.min(40, textLimit())) : t}"`).join(' ') || `[${k.box[2]}x${k.box[3]}]`).join(' | '));
          i = j - 1;
        }
      }
    };
    print(a.tree, 0, false);

    const head = [`viewport ${a.width}, page height ${a.height}${b ? `; @sm = ${b.width}px, page height ${b.height}` : ''}`];
    if (palette.length) head.push(`palette ${palette.map((p) => `${p.name.replace(/^--/, '')}=${p.color}`).join(' ')}`);
    head.push('text styles (family weight size/line-height ratio [ls] [transform] color), most used first:');
    for (const [s, id] of ids) head.push(`  ${id} ${col(s)} ×${styles.get(s)}`);
    if (b) {
      const only = [];
      b.byEl.forEach((o, el) => { if (!a.byEl.has(el) && o.text) only.push(`"${lim(o.text, 30)}"`); });
      if (only.length) head.push(`phone only: ${only.slice(0, 20).join(' ')}${only.length > 20 ? ` (+${only.length - 20})` : ''}`);
    }
    head.push('tree (tag#id.firstclass [x,y,w,h] own styles; Tn = text style; @sm{…} = what changes at the phone width; plain wrappers dropped):');
    return head.concat(lines).join('\n');
  };
})();
