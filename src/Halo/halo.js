document.addEventListener('click', function (event) {
    var tab = event.target instanceof Element ? event.target.closest('[data-halo-tab]') : null;
    var halo = tab ? tab.closest('.bearsunday') : null;
    if (! halo) {
        return;
    }

    event.preventDefault();
    halo.querySelectorAll(':scope > .halo-toolbar [data-halo-tab]').forEach(function (link) {
        link.classList.toggle('halo-tab-active', link === tab);
    });
    halo.querySelectorAll(':scope > .halo-frame > .halo-pane').forEach(function (pane) {
        pane.classList.toggle('halo-pane-active', '#' + pane.id === tab.getAttribute('href'));
    });
});
