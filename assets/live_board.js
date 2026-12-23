// Live updates replace whole columns. Keep what the dispatcher is doing while that happens:
// open "Assign" / "Report failure" panels, typed values and keyboard focus survive the replacement.
document.addEventListener('turbo:before-stream-render', (event) => {
    const render = event.detail.render;

    event.detail.render = async (stream) => {
        const open = [...document.querySelectorAll('details[open][id]')].map((details) => details.id);
        const values = [...document.querySelectorAll('details[open][id] :is(input, select)')]
            .filter((field) => field.id)
            .map((field) => [field.id, field.value]);
        const focused = document.activeElement?.id || null;

        await render(stream);

        for (const id of open) {
            document.getElementById(id)?.setAttribute('open', '');
        }
        for (const [id, value] of values) {
            const field = document.getElementById(id);
            if (field) {
                field.value = value;
            }
        }
        if (focused && document.activeElement?.id !== focused) {
            document.getElementById(focused)?.focus({ preventScroll: true });
        }
    };
});
