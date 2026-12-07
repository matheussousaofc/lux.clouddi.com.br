document.querySelectorAll('[data-catalog-table]').forEach(table => {
  const section = table.closest('[data-catalog-list]');
  const body = table.tBodies[0];
  const rows = Array.from(body.rows);
  const search = section.querySelector('[data-catalog-search]');
  const pageSize = section.querySelector('[data-catalog-page-size]');
  const count = section.querySelector('[data-catalog-count]');
  const pageLabel = section.querySelector('[data-catalog-page]');
  const previous = section.querySelector('[data-catalog-previous]');
  const next = section.querySelector('[data-catalog-next]');
  const exportButton = section.querySelector('[data-catalog-export]');
  const headers = Array.from(table.tHead.rows[0].cells);
  let currentPage = 1;
  let sortColumn = -1;
  let sortDirection = 1;

  const filteredRows = () => {
    const term = search.value.trim().toLocaleLowerCase('pt-BR');
    return rows.filter(row => row.textContent.toLocaleLowerCase('pt-BR').includes(term));
  };

  const cellValue = cell => cell.dataset.sortValue || cell.textContent.trim();

  const render = () => {
    const visibleRows = filteredRows();
    const pageCount = Math.max(1, Math.ceil(visibleRows.length / Number(pageSize.value)));
    currentPage = Math.min(currentPage, pageCount);
    const first = (currentPage - 1) * Number(pageSize.value);
    const currentRows = new Set(visibleRows.slice(first, first + Number(pageSize.value)));

    rows.forEach(row => { row.hidden = !currentRows.has(row); });
    count.textContent = visibleRows.length === 0
      ? '0 registros'
      : `${first + 1}-${Math.min(first + Number(pageSize.value), visibleRows.length)} de ${visibleRows.length} registros`;
    pageLabel.textContent = `${currentPage} / ${pageCount}`;
    previous.disabled = currentPage <= 1;
    next.disabled = currentPage >= pageCount;
  };

  table.querySelectorAll('[data-sort-column]').forEach(button => {
    button.addEventListener('click', () => {
      const column = Number(button.dataset.sortColumn);
      sortDirection = sortColumn === column ? -sortDirection : 1;
      sortColumn = column;
      rows.sort((left, right) => {
        const comparison = cellValue(left.cells[column]).localeCompare(
          cellValue(right.cells[column]),
          'pt-BR',
          { numeric: true, sensitivity: 'base' }
        );
        return comparison * sortDirection;
      });
      rows.forEach(row => body.appendChild(row));
      headers.forEach(header => { header.removeAttribute('aria-sort'); });
      button.closest('th').setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
      currentPage = 1;
      render();
    });
  });

  search.addEventListener('input', () => {
    currentPage = 1;
    render();
  });
  pageSize.addEventListener('change', () => {
    currentPage = 1;
    render();
  });
  previous.addEventListener('click', () => {
    currentPage -= 1;
    render();
  });
  next.addEventListener('click', () => {
    currentPage += 1;
    render();
  });
  exportButton.addEventListener('click', () => {
    const exportHeaders = headers.filter(header => !header.hasAttribute('data-no-export'));
    const exportRows = filteredRows();
    const csvCell = value => {
      const text = String(value).trim();
      const safeText = /^[\t\r\n ]*[=+\-@]/.test(text) ? `'${text}` : text;
      return `"${safeText.replace(/"/g, '""')}"`;
    };
    const lines = [
      exportHeaders.map(header => csvCell(header.textContent)).join(';'),
      ...exportRows.map(row => exportHeaders
        .map(header => {
          const cell = row.cells[header.cellIndex];
          return csvCell(cell.dataset.exportValue || cellValue(cell));
        })
        .join(';')),
    ];
    const blob = new Blob(['\uFEFF', lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `${table.dataset.exportName}.csv`;
    link.click();
    URL.revokeObjectURL(url);
  });

  render();
});
