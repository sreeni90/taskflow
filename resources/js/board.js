// TaskFlow board: drag and drop plus optional revision polling.
// Drag and drop only fills and sends the same move form the keyboard Move
// menu uses, so both go through one server action and the page refreshes
// after every write. Without scripts the Move menu still works.
export function initBoard(root) {
    const form = document.getElementById('drag-move-form');
    if (root.dataset.draggable && form) {
        let dragged = null;

        root.addEventListener('dragstart', (event) => {
            const card = event.target.closest('[data-task-id]');
            if (!card) return;
            dragged = card;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', card.dataset.taskId);
            root.classList.add('is-dragging');
        });

        root.addEventListener('dragend', () => {
            dragged = null;
            root.classList.remove('is-dragging');
            root.querySelectorAll('.drop-target.is-over').forEach((el) => el.classList.remove('is-over'));
        });

        root.addEventListener('dragover', (event) => {
            const list = event.target.closest('.drop-target');
            if (!dragged || !list) return;
            event.preventDefault();
            root.querySelectorAll('.drop-target.is-over').forEach((el) => el !== list && el.classList.remove('is-over'));
            list.classList.add('is-over');
        });

        root.addEventListener('drop', (event) => {
            const list = event.target.closest('.drop-target');
            if (!dragged || !list) return;
            event.preventDefault();
            // Place before the first card whose middle is below the pointer.
            const cards = [...list.querySelectorAll(':scope > [data-task-id]')].filter((c) => c !== dragged);
            const before = cards.find((c) => {
                const box = c.getBoundingClientRect();
                return event.clientY < box.top + box.height / 2;
            });
            form.action = dragged.dataset.moveUrl;
            form.elements.column_id.value = list.dataset.columnId;
            form.elements.before_id.value = before ? before.dataset.taskId : '';
            form.submit();
        });
    }

    // Optional: TASKFLOW_POLL_SECONDS > 0 checks the revision and offers a refresh.
    const seconds = Number(root.dataset.pollSeconds || 0);
    if (seconds > 0) {
        const notice = document.getElementById('board-changed');
        const timer = setInterval(async () => {
            if (document.hidden) return;
            try {
                const response = await fetch(root.dataset.revisionUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) return;
                const { revision } = await response.json();
                if (String(revision) !== root.dataset.revision) {
                    notice.hidden = false;
                    clearInterval(timer);
                }
            } catch {
                // A failed check is ignored; the next write refreshes anyway.
            }
        }, Math.max(seconds, 10) * 1000);
    }
}
