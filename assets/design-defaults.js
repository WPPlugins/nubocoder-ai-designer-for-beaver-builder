// Reads a design's site defaults in a same-origin frame: the most common
// style of body text, each heading level, text links and buttons (weighted by
// text length), hover colors from the stylesheets' :hover rules, the :root
// color variables, fonts the design names but doesn't load, and its Google
// Fonts css2 stylesheets. The plugin turns the result into the "globals"
// format (BBGen_Globals::from_measurements()).
//
// Used by bbgen's design-defaults.html and the Skill's client tool:
// const res = await NBAIDefaults.read(iframe);
window.NBAIDefaults = {
  read: async function (f) {
    const d = f.contentDocument, w = f.contentWindow;
    for (let i = 0; i < 40 && !d.body.innerText.trim(); i++) await new Promise((r) => setTimeout(r, 250));
    await d.fonts.ready;
    await new Promise((r) => setTimeout(r, 300));

    const px = (v) => Math.round(parseFloat(v) * 100) / 100;
    const hex = (c) => {
      const m = c && c.match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?\)/);
      if (!m) return c;
      if (m[4] !== undefined && parseFloat(m[4]) < 1) return `rgba(${m[1]},${m[2]},${m[3]},${m[4]})`;
      return '#' + [m[1], m[2], m[3]].map((n) => (+n).toString(16).padStart(2, '0')).join('').toUpperCase();
    };
    const transparent = (c) => !c || c === 'transparent' || /rgba\([^)]*,\s*0\)$/.test(c);
    const visible = (el) => { const r = el.getBoundingClientRect(); const cs = w.getComputedStyle(el); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none'; };
    const ownText = (el) => [...el.childNodes].filter((n) => n.nodeType === 3).map((n) => n.textContent).join('').trim().length || el.innerText.trim().length;
    // `normal` line height is the font's own (Young Serif ~1.4, mono ~1.3), not
    // always 1.2: measure one line of the same font.
    const normals = new Map();
    const normalRatio = (cs) => {
      const k = cs.fontFamily + '|' + cs.fontWeight + '|' + cs.fontSize + '|' + cs.fontStyle;
      if (!normals.has(k)) {
        const s = d.createElement('span');
        s.textContent = 'Hg';
        s.style.cssText = 'position:absolute;visibility:hidden;white-space:nowrap;line-height:normal;display:inline-block';
        s.style.fontFamily = cs.fontFamily; s.style.fontWeight = cs.fontWeight; s.style.fontSize = cs.fontSize; s.style.fontStyle = cs.fontStyle;
        d.body.appendChild(s);
        normals.set(k, Math.round(s.getBoundingClientRect().height / parseFloat(cs.fontSize) * 100) / 100);
        s.remove();
      }
      return normals.get(k);
    };
    const font = (el) => {
      const cs = w.getComputedStyle(el);
      return {
        family: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
        weight: cs.fontWeight,
        size: px(cs.fontSize),
        line_height: cs.lineHeight === 'normal' ? normalRatio(cs) : Math.round(parseFloat(cs.lineHeight) / parseFloat(cs.fontSize) * 100) / 100,
        letter_spacing: cs.letterSpacing === 'normal' ? 0 : px(cs.letterSpacing),
        transform: cs.textTransform,
        decoration: cs.textDecorationLine,
        style: cs.fontStyle,
        color: hex(cs.color),
      };
    };
    // The style most of the text has (by characters), and how much text that is.
    const common = (els, styleOf) => {
      const count = new Map();
      for (const el of els) {
        if (!visible(el)) continue;
        const s = JSON.stringify(styleOf(el));
        count.set(s, (count.get(s) || 0) + Math.max(1, ownText(el)));
      }
      let best = null, n = 0, total = 0;
      for (const [s, c] of count) { total += c; if (c > n) { best = s; n = c; } }
      return best ? Object.assign(JSON.parse(best), { share: Math.round(n / total * 100) / 100, count: els.length }) : null;
    };

    // :hover rules (same-origin sheets, inside media queries too) that match an element.
    const rules = [];
    const walk = (list) => { for (const r of list) { if (r.selectorText) rules.push(r); else if (r.cssRules) walk(r.cssRules); } };
    for (const sh of d.styleSheets) { try { walk(sh.cssRules); } catch (e) { /* cross-origin */ } }
    const resolveVar = (v) => v.replace(/var\((--[\w-]+)(?:,[^)]*)?\)/g, (m, name) => w.getComputedStyle(d.documentElement).getPropertyValue(name).trim() || m);
    const hover = (el) => {
      const res = {};
      for (const r of rules) {
        if (!r.selectorText.includes(':hover')) continue;
        const match = r.selectorText.split(',').some((sel) => sel.includes(':hover') && (() => { try { return el.matches(sel.replace(/:hover/g, '').trim() || '*'); } catch (e) { return false; } })());
        if (!match) continue;
        for (const [prop, key] of [['color', 'color'], ['background-color', 'bg'], ['background', 'bg'], ['border-color', 'border_color']]) {
          const v = r.style.getPropertyValue(prop);
          if (v) {
            // A color through the browser, so names and variables come out as rgb.
            const probe = d.createElement('span');
            probe.style.color = resolveVar(v).split(/\s+(?![^(]*\))/)[0];
            d.body.appendChild(probe);
            res[key] = hex(w.getComputedStyle(probe).color);
            probe.remove();
          }
        }
      }
      return res;
    };

    // On a light background? (the first opaque background up the tree; an
    // image or gradient without a color counts as dark, like a hero photo).
    const lum = (c) => { const m = c.match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)/); return m ? (0.2126 * m[1] + 0.7152 * m[2] + 0.0722 * m[3]) / 255 : 1; };
    const onLight = (el) => {
      for (let a = el; a; a = a.parentElement) {
        const cs = w.getComputedStyle(a);
        if (!transparent(cs.backgroundColor)) return lum(cs.backgroundColor) > 0.5;
        if (cs.backgroundImage !== 'none') return false;
      }
      return true;
    };
    // The color most of the light-background text has: dark sections (white
    // text) are exceptions the page styles itself, not the site default.
    const colorOn = (els, colorOf) => { const r = common(els.filter(onLight), (el) => ({ c: colorOf(el) })); return r ? r.c : undefined; };

    // The design's base rules: a stylesheet rule on the bare element
    // (`body`, `p`, `a`, `h3`…) is the site default its author meant; the
    // most common element style is only a fallback (a page full of cards
    // would otherwise hand its card text to every module).
    const bare = (tags, props) => rules.some((r) => !r.selectorText.includes(':') && r.selectorText.split(',').some((sel) => tags.includes(sel.trim())) && props.some((p) => r.style.getPropertyValue(p)));
    const probe = (tag, inside) => {
      const el = d.createElement(tag);
      if (tag === 'a') el.href = '#';
      el.textContent = 'Probe';
      (inside || d.body).appendChild(el);
      return el;
    };
    const fontProps = ['font', 'font-family', 'font-size', 'font-weight', 'line-height', 'letter-spacing', 'color', 'text-transform'];

    const res = { width: Math.round(f.getBoundingClientRect().width) };
    const body = font(d.body);
    res.body = body;

    // Body text: paragraphs and list items outside headers/footers/nav.
    const textEls = [...d.querySelectorAll('p, li, dd, blockquote, td')].filter((el) => !el.closest('nav, header, footer, button, a.button, .btn') && el.innerText.trim());
    res.text = common(textEls, (el) => { const f = font(el); return { family: f.family, weight: f.weight, size: f.size, line_height: f.line_height, letter_spacing: f.letter_spacing }; });
    if (res.text) res.text.color = colorOn(textEls, (el) => font(el).color);
    if (bare(['body', 'html', 'p'], fontProps)) {
      const el = probe('p');
      const f = font(el);
      res.text = { family: f.family, weight: f.weight, size: f.size, line_height: f.line_height, letter_spacing: f.letter_spacing, color: f.color, share: 1, from: 'css' };
      el.remove();
    }

    for (let i = 1; i <= 6; i++) {
      const hs = [...d.querySelectorAll('h' + i)];
      res['h' + i] = common(hs, (el) => { const f = font(el); delete f.decoration; delete f.style; delete f.color; return f; });
      if (res['h' + i]) res['h' + i].color = colorOn(hs, (el) => font(el).color);
      // Base rule, unless every heading of this level on the page agrees on another style.
      if (!(res['h' + i] && res['h' + i].share === 1) && (bare(['h' + i, 'h1, h2, h3, h4, h5, h6'], fontProps) || rules.some((r) => !r.selectorText.includes(':') && r.selectorText.split(',').map((x) => x.trim()).includes('h' + i) && fontProps.some((p) => r.style.getPropertyValue(p))))) {
        const el = probe('h' + i);
        const f = font(el);
        delete f.decoration; delete f.style;
        el.remove();
        // A base rule that sets no size or font (only `color`, `margin`…) says
        // nothing about the size: keep what the page's headings show, and take
        // only the rule's own properties from the probe (else the probe's size
        // is the browser default, 1.5em for an h2).
        const sizing = rules.some((r) => !r.selectorText.includes(':') && r.selectorText.split(',').map((x) => x.trim()).includes('h' + i) && ['font', 'font-size'].some((p) => r.style.getPropertyValue(p)));
        if (!sizing && res['h' + i]) {
          const own = rules.filter((r) => !r.selectorText.includes(':') && r.selectorText.split(',').map((x) => x.trim()).includes('h' + i));
          if (own.some((r) => r.style.getPropertyValue('color'))) res['h' + i].color = f.color;
          if (own.some((r) => r.style.getPropertyValue('font-family'))) res['h' + i].family = f.family;
          if (own.some((r) => r.style.getPropertyValue('font-weight'))) res['h' + i].weight = f.weight;
        } else {
          res['h' + i] = Object.assign(f, { share: 1, count: hs.length, from: 'css' });
        }
      }
    }

    // Fluid heading sizes (`clamp(min, pref, max)`): the measured size holds at
    // this width only; the largest is the design's size on wide screens.
    const declaredSize = (el) => {
      if (el.style.fontSize) return el.style.fontSize;
      let v = '';
      for (const r of rules) { try { if (r.style.getPropertyValue('font-size') && el.matches(r.selectorText)) v = r.style.getPropertyValue('font-size'); } catch (e) { /* bad selector */ } }
      return v;
    };
    for (let i = 1; i <= 6; i++) {
      if (!res['h' + i]) continue;
      for (const el of d.querySelectorAll('h' + i)) {
        const m = declaredSize(el).match(/^clamp\(\s*([\d.]+)px\s*,([^,]+),\s*([\d.]+)px\s*\)$/);
        if (!m || px(w.getComputedStyle(el).fontSize) !== res['h' + i].size) continue;
        // The preferred value: "5.6vw" or "1rem + 2vw" / "16px + 2vw".
        const vw = m[2].match(/([\d.]+)vw/), add = m[2].match(/([\d.]+)(px|rem)\s*\+/);
        const at = (width) => {
          const v = (vw ? +vw[1] * width / 100 : 0) + (add ? +add[1] * (add[2] === 'rem' ? 16 : 1) : 0);
          return Math.round(Math.min(+m[3], Math.max(+m[1], v)) * 100) / 100;
        };
        res['h' + i].fluid = { min: +m[1], max: +m[3], lg: vw ? at(1195) : null, md: vw ? at(992) : null };
        break;
      }
    }
    res.smoothing = w.getComputedStyle(d.body).webkitFontSmoothing || '';

    // Buttons: <button>, submit inputs, and links that look like buttons (a background or border and padding).
    const looksLikeButton = (el) => {
      const cs = w.getComputedStyle(el);
      return el.matches('button, input[type=submit], input[type=button], [class*=btn], [class*=button]') ||
        ((!transparent(cs.backgroundColor) || parseFloat(cs.borderTopWidth) > 0) && parseFloat(cs.paddingLeft) >= 8 && parseFloat(cs.paddingTop) >= 4);
    };
    let buttons = [...d.querySelectorAll('a, button, input[type=submit], input[type=button]')].filter((el) => el.innerText && el.innerText.trim() && looksLikeButton(el) && !el.closest('nav'));
    // Buttons the design names as such win over links that only look like
    // one (cards with a background and padding).
    // First what a class names a button, then real <button>s with a
    // background or border (not bare toggles such as FAQ questions).
    const byClass = buttons.filter((el) => el.matches('.btn, .button, [class*="btn-"], [class*="button-"], .wp-element-button, .wp-block-button__link'));
    const real = buttons.filter((el) => el.matches('button, input[type=submit], input[type=button]') && (() => { const cs = w.getComputedStyle(el); return !transparent(cs.backgroundColor) || parseFloat(cs.borderTopWidth) > 0; })());
    if (byClass.filter(visible).length) buttons = byClass;
    else if (real.filter(visible).length) buttons = real;
    const buttonStyle = (el) => {
      const cs = w.getComputedStyle(el);
      const f = font(el.querySelector('span') && el.children.length === 1 ? el.children[0] : el);
      return {
        family: f.family, weight: f.weight, size: f.size, line_height: f.line_height, letter_spacing: f.letter_spacing, transform: f.transform,
        color: hex(cs.color), bg: transparent(cs.backgroundColor) ? 'transparent' : hex(cs.backgroundColor),
        padding: ['top', 'right', 'bottom', 'left'].map((s) => px(cs['padding' + s[0].toUpperCase() + s.slice(1)])).join(' '),
        radius: px(cs.borderTopLeftRadius),
        border: parseFloat(cs.borderTopWidth) > 0 && cs.borderTopStyle !== 'none' ? `${px(cs.borderTopWidth)}px ${cs.borderTopStyle} ${hex(cs.borderTopColor)}` : 'none',
      };
    };
    res.button = common(buttons, buttonStyle);
    if (res.button) {
      const el = buttons.find((b) => visible(b) && JSON.stringify(buttonStyle(b)) === JSON.stringify((({ share, count, ...s }) => s)(res.button)));
      if (el) res.button.hover = hover(el);
    }

    // Text links: inside running text, not styled as buttons.
    const links = [...d.querySelectorAll('p a, li a, dd a, td a')].filter((a) => !looksLikeButton(a) && !a.closest('nav, header, footer'));
    res.link = common(links, (a) => { const f = font(a); return { decoration: f.decoration, weight: f.weight }; });
    if (res.link) res.link.color = colorOn(links, (a) => font(a).color) || common(links, (a) => ({ c: font(a).color })).c;
    if (bare(['a'], ['color', 'text-decoration', 'text-decoration-line', 'font-weight'])) {
      const el = probe('a', probe('p'));
      const f = font(el);
      res.link = { color: f.color, decoration: f.decoration, weight: f.weight, share: 1, from: 'css', hover: hover(el) };
      el.parentElement.remove();
    }
    if (res.link && !res.link.hover) {
      const el = links.find((a) => visible(a) && font(a).color === res.link.color);
      if (el) res.link.hover = hover(el);
    }

    // Layout: the content width (centered max-width), section padding and the
    // spacing around text blocks (what BB's row padding and module margins mean).
    const sides = (cs, p) => ['Top', 'Right', 'Bottom', 'Left'].map((s) => px(cs[p + s])).join(' ');
    // Centered containers: a px max-width with equal side margins (auto), or,
    // once the window is narrower than that max-width, equal side padding.
    const centered = [...d.querySelectorAll('body *')].filter((el) => { const cs = w.getComputedStyle(el); return cs.maxWidth.endsWith('px') && cs.marginLeft === cs.marginRight && (parseFloat(cs.marginLeft) > 0 || (parseFloat(cs.paddingLeft) > 0 && cs.paddingLeft === cs.paddingRight && el.getBoundingClientRect().width < parseFloat(cs.maxWidth))); });
    // Sections: the innermost of these (a <main> holding them all would
    // outweigh them by its text).
    const candidates = [...d.querySelectorAll('body > *, section, header, footer, main > *')].filter((el) => el.matches(':not(script, style, noscript)') && visible(el));
    const sections = candidates.filter((el) => !candidates.some((o) => o !== el && el.contains(o)));
    // The content box: a centered container's max-width without its own side
    // padding (border-box), which becomes the row's side padding in BB.
    const inner = (el) => { const cs = w.getComputedStyle(el); const pad = cs.boxSizing === 'border-box' ? px(cs.paddingLeft) + px(cs.paddingRight) : 0; return px(cs.maxWidth) - pad; };
    const blocks = [...d.querySelectorAll('p, h1, h2, h3, h4, h5, h6')].filter((el) => !el.closest('nav, header, footer'));
    const top = (els, f) => { const r = common(els, (el) => ({ v: f(el) })); return r ? r.v : null; };
    res.layout = {
      content_width: top(centered, inner),
      content_padding: top(centered, (el) => px(w.getComputedStyle(el).paddingLeft)),
      full_bleed: top(sections, (el) => Math.abs(el.getBoundingClientRect().width - d.documentElement.clientWidth) < 2),
      row_padding: top(sections, (el) => sides(w.getComputedStyle(el), 'padding')),
      module_margin: top(blocks, (el) => sides(w.getComputedStyle(el), 'margin')),
    };
    // Blocks spaced one by one (no margin most of them share): 0, and each
    // module gets its own margin, rather than one card's margin site-wide.
    const shared = common(blocks, (el) => ({ v: sides(w.getComputedStyle(el), 'margin') }));
    if (shared && shared.share < 0.5) res.layout.module_margin = '0 0 0 0';

    // Palette: :root color variables.
    res.palette = {};
    for (const r of rules) {
      if (!/^(:root|html)$/.test(r.selectorText.trim())) continue;
      for (const prop of r.style) {
        if (!prop.startsWith('--') || prop.startsWith('--wp')) continue;
        const v = w.getComputedStyle(d.documentElement).getPropertyValue(prop).trim();
        if (v && CSS.supports('color', v) && !/^(inherit|initial|unset|currentcolor)$/i.test(v)) {
          const probe = d.createElement('span');
          probe.style.color = v;
          d.body.appendChild(probe);
          res.palette[prop.slice(2)] = hex(w.getComputedStyle(probe).color);
          probe.remove();
        }
      }
    }
    // Families the design names but the browser doesn't have: their measurements are of a fallback.
    const families = new Set([res.body, res.text, res.button, ...[1, 2, 3, 4, 5, 6].map((i) => res['h' + i])].filter(Boolean).map((s) => s.family));
    // A family is there if the design declares any face of it (only the
    // weights in use get loaded) or the system has it.
    const declared = new Set([...d.fonts].map((ff) => ff.family.replace(/["']/g, '')));
    const system = ['Georgia', 'Arial', 'Helvetica', 'Times New Roman', 'Verdana', 'Courier New'];
    res.fonts_missing = [...families].filter((fam) => !declared.has(fam) && !system.includes(fam) && !d.fonts.check(`16px "${fam}"`));
    // Google Fonts css2 stylesheets the design loads: installed as they are
    // (`wp bbgen font --google`), they keep axes such as optical size that
    // BB's own Google Fonts request drops.
    res.google_fonts = [...new Set([...d.querySelectorAll('link[href*="fonts.googleapis.com/css2"]')].map((l) => l.href))];
    return res;
  },
};
