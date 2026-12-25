// Admin "create content" form: show only the fields for the chosen type.
function toggleAdminFields() {
  var kind = document.getElementById('kind');
  if (!kind) return;
  var body = document.getElementById('bodyField');
  var eventField = document.getElementById('eventField');
  var match = document.getElementById('matchFields');
  var poll = document.getElementById('pollFields');
  if (!body) return;
  var k = kind.value;
  body.hidden = (k === 'match' || k === 'poll');
  if (eventField) eventField.hidden = (k !== 'event');
  if (match) match.hidden = (k !== 'match');
  if (poll) poll.hidden = (k !== 'poll');
}
document.addEventListener('DOMContentLoaded', toggleAdminFields);

// Mobile menu toggle (PHP site header).
document.addEventListener('DOMContentLoaded', function () {
  var btn = document.querySelector('.menu-btn');
  var nav = document.getElementById('main-nav');
  if (!btn || !nav) return;
  btn.addEventListener('click', function () {
    var open = nav.classList.toggle('open');
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
});

/* Player spotlight auto-slider */
document.addEventListener('DOMContentLoaded', function () {
  var track = document.querySelector('.spot-track');
  if (!track) return;
  var slides = track.children.length, i = 0, timer = null;
  var count = document.querySelector('.spot-count');
  function show(n) {
    i = (n + slides) % slides;
    track.style.transform = 'translateX(-' + (i * 100) + '%)';
    if (count) count.textContent = String(i + 1).padStart(2, '0') + ' / ' + String(slides).padStart(2, '0');
  }
  function auto() { clearInterval(timer); if (slides > 1) timer = setInterval(function () { show(i + 1); }, 4000); }
  var prev = document.querySelector('.spot-prev'), next = document.querySelector('.spot-next');
  if (prev) prev.addEventListener('click', function () { show(i - 1); auto(); });
  if (next) next.addEventListener('click', function () { show(i + 1); auto(); });
  show(0); auto();
});

/* Mobile admin three-dot nav */
document.addEventListener('DOMContentLoaded', function () {
  var dots = document.querySelector('.admin-dots');
  var nav = document.querySelector('.admin-nav');
  if (!dots || !nav) return;
  dots.addEventListener('click', function () {
    var open = nav.classList.toggle('open');
    dots.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
});
