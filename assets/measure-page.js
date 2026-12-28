/**
 * The measuring page (NBAI_Preview::measure_page): loads the preview in a
 * frame at the asked width, measures it with measure-core.js and writes the
 * result into <pre id="nbai-out"> for headless Chrome's --dump-dom.
 * Settings come in NBAIMeasurePage { width, vh, src, unknown }.
 */
// Each family the content's text is drawn in: loaded (a web font), generic, or none.
function fontStates(f) {
	var doc = f.contentDocument, win = f.contentWindow, used = {}, faces = {}, out = {};
	var generic = /^(serif|sans-serif|monospace|cursive|fantasy|system-ui|ui-[a-z-]+)$/i;
	doc.querySelectorAll('.fl-builder-content *').forEach(function (el) {
		var text = false;
		el.childNodes.forEach(function (n) { if (3 === n.nodeType && n.textContent.trim()) { text = true; } });
		if (text) { used[win.getComputedStyle(el).fontFamily.split(',')[0].replace(/["']/g, '').trim()] = 1; }
	});
	doc.fonts.forEach(function (ff) {
		var n = ff.family.replace(/["']/g, '');
		if ('loaded' === ff.status || !faces[n]) { faces[n] = ff.status; }
	});
	Object.keys(used).forEach(function (k) { out[k] = generic.test(k) ? 'generic' : ('loaded' === faces[k] ? 'loaded' : (faces[k] || 'none')); });
	return out;
}
(async function () {
	var out = document.getElementById('nbai-out');
	try {
		var f = document.createElement('iframe');
		f.style.width = NBAIMeasurePage.width + 'px';
		f.style.height = NBAIMeasurePage.vh + 'px';
		await new Promise(function (r) { f.onload = r; f.src = NBAIMeasurePage.src; document.body.appendChild(f); });
		await f.contentDocument.fonts.ready;
		await new Promise(function (r) { setTimeout(r, 300); });
		await NBAIMeasure.settle(f);
		var m = NBAIMeasure.fingerprint(f, '.fl-builder-content');
		m.width = NBAIMeasurePage.width;
		m.fonts = fontStates(f);
		// Named in the layout but BB doesn't know them: it writes no CSS for them.
		NBAIMeasurePage.unknown.forEach(function (k) { m.fonts[k] = 'unknown'; });
		out.textContent = JSON.stringify(m);
	} catch (e) {
		out.textContent = JSON.stringify({ error: String(e) });
	}
})();
