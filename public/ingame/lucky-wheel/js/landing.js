// The public pages: tabs (Components/Landing), the first screen's switches and Lucky Wheel, the
// picture viewer (PictureViewer.razor) and the feature guide (Components/Pages/FeaturesPage.razor).
// Loaded once by App.razor and bound to the document, so it also works when the live connection
// draws the page again.
(function () {
    var $ = function (selector) { return document.querySelector(selector); };
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)');

    // ---- Lucky Wheel: the client's own movement. Half a second up to two turns a second, a
    // run, then a slow-down over two and a half turns onto the prize.
    var prizes = ['+7 Break Heaven Sword', '25 Global chatting', '500 Silk', '5 Magic stone of luck', '50 Intensifying Elixir', '100 Gift Silk', '120 Arena Coin', '10 Reverse scroll'];
    function spin(wheel, prize) {
        var left = wheel.querySelector('[data-wheel-left]'), result = wheel.querySelector('[data-wheel-result]'), button = wheel.querySelector('[data-wheel-spin]');
        if (wheel.classList.contains('is-turning') || +left.textContent < 1) return;
        left.textContent = left.textContent - 1;
        result.textContent = '';
        wheel.classList.remove('is-won');
        wheel.classList.add('is-turning');
        var from = wheel.turned || 0, end = 1 - prize / 8;             // the prize stands under the pointer
        var up = 0.5, speed = 2, slow = 2.5, atSpeed = from + speed * up / 2;
        var to = Math.ceil(atSpeed + 1.6 + slow - end) + end, run = (to - slow - atSpeed) / speed, down = 2 * slow / speed;
        var began = performance.now();
        function done() {
            wheel.turned = to % 1;
            wheel.style.setProperty('--a', to % 1 * 360 + 'deg');
            wheel.classList.remove('is-turning');
            wheel.classList.add('is-won');
            result.textContent = 'You won ' + prizes[prize] + '!';
            button.disabled = +left.textContent < 1;
        }
        if (calm.matches) { done(); return; }
        requestAnimationFrame(function step(now) {
            var t = (now - began) / 1000, rest = (t - up - run) / down;
            if (rest >= 1) { done(); return; }
            var a = t < up ? from + speed * t * t / (2 * up) : rest < 0 ? atSpeed + speed * (t - up) : to - slow * (1 - rest) * (1 - rest);
            wheel.style.setProperty('--a', (a % 1 * 360).toFixed(2) + 'deg');
            requestAnimationFrame(step);
        });
    }
    document.addEventListener('click', function (e) {
        var button = e.target.closest('[data-wheel-spin]');
        if (button) spin(button.closest('[data-wheel]'), Math.floor(Math.random() * prizes.length));
    });
    // Once by itself, when the window has opened and is on the screen.
    var first = $('[data-hero] [data-wheel]');
    if (first && !calm.matches && 'IntersectionObserver' in window) {
        var seen = new IntersectionObserver(function (entries) {
            if (!entries.some(function (x) { return x.isIntersecting; })) return;
            seen.disconnect();
            setTimeout(function () { if (!first.classList.contains('is-won')) spin(first, 2); }, 1700);
        }, { threshold: 0.6 });
        seen.observe(first);
    }
})();
