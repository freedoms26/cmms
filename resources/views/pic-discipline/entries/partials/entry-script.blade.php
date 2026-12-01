{{--
    Saves a completed date as soon as a .pic-discipline-entry date input
    changes, updates its .pic-discipline-entry-badge with the server's
    recomputed status, and bumps the enclosing item's and PIC's aggregate
    counters (Total A/B/%, Average) in place — same delegated
    change-listener shape as partials/assign-pic-script. The aggregate
    bump is a no-op wherever those elements aren't on the page (e.g. if
    this partial is ever reused somewhere without the report's summary
    markup). Param: baseUrl (e.g. '/pic-discipline/entries').
--}}
<script>
    document.addEventListener('change', function (e) {
        const input = e.target.closest('.pic-discipline-entry');
        if (!input) return;

        const id = input.dataset.id;
        const itemId = input.dataset.itemId;
        const picId = input.dataset.picId;
        const prevStatus = input.dataset.prevStatus;
        const badge = document.querySelector(`.pic-discipline-entry-badge[data-for="${id}"]`);
        const toneClass = { PENDING: 'badge-neutral', ACHIEVED: 'badge-success', BREACH: 'badge-danger' };
        const labelText = { PENDING: 'Pending', ACHIEVED: 'A', BREACH: 'B' };

        fetch(@js(rtrim($baseUrl, '/')) + `/${id}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify({ completed_date: input.value || null })
        })
            .then((r) => r.ok ? r.json() : Promise.reject())
            .then((data) => {
                if (badge) {
                    badge.textContent = labelText[data.status] ?? data.status;
                    badge.className = badge.className.replace(/badge-\S+/g, '').trim();
                    badge.classList.add(toneClass[data.status] || 'badge-neutral');
                }

                if (data.status !== prevStatus) {
                    bumpPicDisciplineCounts(itemId, picId, prevStatus, data.status);
                    input.dataset.prevStatus = data.status;
                }
            })
            .catch(() => {
                if (badge) badge.textContent = '!';
            });
    });

    function picDisciplineTone(percent) {
        if (percent >= 90) return 'badge-success';
        if (percent >= 75) return 'badge-warning';
        return 'badge-danger';
    }

    function picDisciplineApplyDelta(achieved, breach, prevStatus, newStatus) {
        if (prevStatus === 'ACHIEVED') achieved--;
        if (prevStatus === 'BREACH') breach--;
        if (newStatus === 'ACHIEVED') achieved++;
        if (newStatus === 'BREACH') breach++;

        const total = achieved + breach;
        const percent = total > 0 ? Math.round((achieved / total) * 10000) / 100 : 0;

        return { achieved, breach, percent };
    }

    function bumpPicDisciplineCounts(itemId, picId, prevStatus, newStatus) {
        const details = document.querySelector(`details[data-item-id="${itemId}"][data-pic-id="${picId}"]`);
        if (details) {
            const achievedEl = details.querySelector('.pd-item-achieved');
            const breachEl = details.querySelector('.pd-item-breach');
            const percentEl = details.querySelector('.pd-item-percent');
            const percentBadge = details.querySelector('.pd-item-percent-badge');

            const { achieved, breach, percent } = picDisciplineApplyDelta(
                parseInt(achievedEl?.textContent ?? '0', 10),
                parseInt(breachEl?.textContent ?? '0', 10),
                prevStatus,
                newStatus
            );

            if (achievedEl) achievedEl.textContent = achieved;
            if (breachEl) breachEl.textContent = breach;
            if (percentEl) percentEl.textContent = percent;
            if (percentBadge) {
                percentBadge.className = percentBadge.className.replace(/badge-\S+/g, '').trim();
                percentBadge.classList.add(picDisciplineTone(percent));
            }
        }

        const avgBadge = document.querySelector(`.pd-average-badge[data-pic-id="${picId}"]`);
        if (avgBadge) {
            const { achieved, breach, percent } = picDisciplineApplyDelta(
                parseInt(avgBadge.dataset.achieved ?? '0', 10),
                parseInt(avgBadge.dataset.breach ?? '0', 10),
                prevStatus,
                newStatus
            );

            avgBadge.dataset.achieved = achieved;
            avgBadge.dataset.breach = breach;
            avgBadge.textContent = percent + '%';
            avgBadge.className = avgBadge.className.replace(/badge-\S+/g, '').trim();
            avgBadge.classList.add(picDisciplineTone(percent));
        }
    }
</script>
