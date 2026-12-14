(function () {
    'use strict';
    var btn = document.getElementById('dsMobileToggle');
    var nav = document.getElementById('dsNavBar');
    if (btn && nav) {
        btn.addEventListener('click', function () {
            var open = nav.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }
})();
