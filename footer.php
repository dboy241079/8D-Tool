</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('[data-confirm]').forEach(btn => {
    btn.addEventListener('click', function (e) {
        if (!confirm(this.dataset.confirm || 'Bist du sicher?')) {
            e.preventDefault();
        }
    });
});


function updateStepAccordionVisuals() {
    document.querySelectorAll('#stepsAccordion .claim-step-item').forEach(item => {
        const collapseEl = item.querySelector('.accordion-collapse');
        item.classList.toggle('is-open', !!collapseEl && collapseEl.classList.contains('show'));
    });
}

document.querySelectorAll('#stepsAccordion .accordion-collapse').forEach(collapseEl => {
    collapseEl.addEventListener('shown.bs.collapse', updateStepAccordionVisuals);
    collapseEl.addEventListener('hidden.bs.collapse', updateStepAccordionVisuals);
});

updateStepAccordionVisuals();

function openEightDStep(targetHash, shouldScroll = true) {
    if (!targetHash || !targetHash.startsWith('#step')) return;

    const collapseEl = document.querySelector(targetHash);
    if (!collapseEl || !collapseEl.classList.contains('accordion-collapse')) return;

    const collapse = bootstrap.Collapse.getOrCreateInstance(collapseEl, { toggle: false });
    collapse.show();

    if (shouldScroll) {
        const item = collapseEl.closest('.claim-step-item') || collapseEl.closest('.accordion-item') || collapseEl;
        setTimeout(() => {
            item.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 180);
    }
}

document.querySelectorAll('.eightd-step[href^="#step"]').forEach(link => {
    link.addEventListener('click', function (e) {
        e.preventDefault();
        const targetHash = this.getAttribute('href');
        openEightDStep(targetHash, true);

        if (history.pushState) {
            history.pushState(null, '', targetHash);
        } else {
            window.location.hash = targetHash;
        }
    });
});

if (window.location.hash && window.location.hash.startsWith('#step')) {
    window.addEventListener('load', () => {
        openEightDStep(window.location.hash, true);
    });
}
</script>
</body>
</html>
