document.querySelectorAll('button[data-wait]').forEach(function (b) { b.form.addEventListener('submit', function () { setTimeout(function () { b.disabled = true; b.textContent = b.dataset.wait; }); }); });
var go = document.getElementById('go'), left = document.getElementById('left');
if (go) go.onclick = function () {
  go.disabled = true; var fails = 0;
  (function step() {
    var d = new FormData(); d.append('do', 'check'); d.append('csrf', go.dataset.csrf);
    fetch('./', { method: 'POST', body: d }).then(function (r) { return r.json(); }).then(function (j) {
      fails = 0;
      if (j.busy) { left.textContent = 'Another check is running, waiting.'; return setTimeout(step, 5000); }
      left.textContent = j.left ? j.left + ' websites left. Please keep this page open.' : 'Done. Go to "Write".'; if (j.left) setTimeout(step, 800);
    }).catch(function () { if (++fails < 4) setTimeout(step, 4000); else { left.textContent = 'Stopped. Please reload the page and press the button again.'; go.disabled = false; } });
  })();
};
