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
