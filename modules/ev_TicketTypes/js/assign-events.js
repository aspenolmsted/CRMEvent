(function () {
    var table = document.getElementById('assign-events-table');
    var search = document.getElementById('assign-search');
    var program = document.getElementById('assign-program');
    var from = document.getElementById('assign-from');
    var to = document.getElementById('assign-to');
    var count = document.getElementById('assign-count');
    if (!table || !search || !program || !from || !to || !count) return;

    var rows = table.tBodies[0].rows;
    function updateCount() {
        var selected = 0;
        for (var i = 0; i < rows.length; i++) {
            var checkbox = rows[i].querySelector('input[type="checkbox"]');
            if (checkbox && checkbox.checked && !checkbox.disabled) selected++;
        }
        count.textContent = String(selected);
    }
    function filter() {
        var term = search.value.toLowerCase().trim();
        for (var i = 0; i < rows.length; i++) {
            var row = rows[i];
            var date = row.getAttribute('data-date');
            var visible = (!term || row.getAttribute('data-name').toLowerCase().indexOf(term) !== -1)
                && (!program.value || row.getAttribute('data-program') === program.value)
                && (!from.value || (date && date >= from.value))
                && (!to.value || (date && date <= to.value));
            row.style.display = visible ? '' : 'none';
        }
    }

    search.addEventListener('input', filter);
    program.addEventListener('change', filter);
    from.addEventListener('change', filter);
    to.addEventListener('change', filter);
    document.getElementById('assign-select-visible').addEventListener('click', function () {
        for (var i = 0; i < rows.length; i++) {
            var checkbox = rows[i].querySelector('input[type="checkbox"]');
            if (rows[i].style.display !== 'none' && checkbox && !checkbox.disabled) checkbox.checked = true;
        }
        updateCount();
    });
    document.getElementById('assign-clear').addEventListener('click', function () {
        for (var i = 0; i < rows.length; i++) {
            var checkbox = rows[i].querySelector('input[type="checkbox"]');
            if (checkbox && !checkbox.disabled) checkbox.checked = false;
        }
        updateCount();
    });
    for (var i = 0; i < rows.length; i++) {
        var checkbox = rows[i].querySelector('input[type="checkbox"]');
        if (checkbox) checkbox.addEventListener('change', updateCount);
    }
    filter();
    updateCount();
}());
