/* Zvolený vzhľad (svetlý/tmavý) sa nastaví ešte pred vykreslením stránky, aby pri otvorení nepreblikla. */
(function () {
	var t = null;
	try { t = localStorage.getItem('rcp-tema'); } catch (e) {}
	if (t !== 'tmava' && t !== 'svetla') return;
	document.documentElement.setAttribute('data-tema', t);
	Array.prototype.forEach.call(document.querySelectorAll('meta[name=theme-color]'), function (m) { m.content = t === 'tmava' ? '#0e1411' : '#ffffff'; });
})();
