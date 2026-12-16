document.querySelectorAll('.cc-pass__flip:not([data-ready])').forEach(button => {
    const body = button.querySelector('.cc-pass__body');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    let turns = 0;
    let drag;
    let moved = false;

    function position(angle, pitch, roll, x, y) {
        body.style.setProperty('--turn', angle + 'deg');
        body.style.setProperty('--pitch', pitch + 'deg');
        body.style.setProperty('--roll', roll + 'deg');
        body.style.setProperty('--light-x', x + '%');
        body.style.setProperty('--light-y', y + '%');
        body.style.setProperty('--gleam', (104 - x * 1.1) + '%');
    }

    function settle(next) {
        turns = next;
        const back = Math.abs(turns % 2) === 1;
        button.setAttribute('aria-pressed', String(back));
        position(turns * 180 - (back ? 0 : 11), back ? 0 : 9, back ? 0 : -4, back ? 98 : 23, 8);
    }

    button.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0) return;
        moved = false;
        if (reduced.matches) return;
        drag = { id: event.pointerId, x: event.clientX, y: event.clientY, rotation: 0 };
        button.setPointerCapture(event.pointerId);
    });

    button.addEventListener('pointermove', event => {
        if (!event.isPrimary || reduced.matches) return;
        const bounds = button.getBoundingClientRect();
        const x = (event.clientX - bounds.left) / bounds.width;
        const y = (event.clientY - bounds.top) / bounds.height;
        if (drag && drag.id === event.pointerId) {
            const delta = event.clientX - drag.x;
            if (!moved && Math.abs(delta) < 6) return;
            moved = true;
            button.dataset.drag = '';
            drag.rotation = delta * 360 / bounds.width;
            const pitch = Math.max(-28, Math.min(28, (drag.y - event.clientY) / 3));
            position(turns * 180 + drag.rotation, pitch, 0, x * 100, y * 100);
        } else if (event.pointerType === 'mouse' && turns % 2 === 0) {
            position(turns * 180 + (x - .5) * 31, (0.5 - y) * 24, -2, x * 100, y * 100);
        }
    });

    button.addEventListener('lostpointercapture', event => {
        if (!drag || event.pointerId !== drag.id) return;
        delete button.dataset.drag;
        if (moved) {
            const step = Math.round(drag.rotation / 180);
            settle(turns + (step || (Math.abs(drag.rotation) > 48 ? Math.sign(drag.rotation) : 0)));
        }
        drag = null;
    });
    button.addEventListener('pointerleave', () => { if (!drag) settle(turns); });
    button.addEventListener('click', event => {
        if (!moved || event.detail === 0) settle(turns + 1);
        moved = false;
    });
    settle(0);
    button.dataset.ready = 'true';
});
