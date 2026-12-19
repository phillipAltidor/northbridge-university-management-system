/* Keep reviewed source selections paired; the server independently validates every choice. */
(() => {
    'use strict';
    const source = document.querySelector('[data-reviewed-program-source]');
    const documentChoice = document.querySelector('[data-reviewed-program-document]');
    if (!source || !documentChoice) return;
    source.addEventListener('change', () => {
        documentChoice.value = source.selectedOptions[0]?.dataset.sourceSha || '';
    });
    documentChoice.addEventListener('change', () => {
        source.value = documentChoice.selectedOptions[0]?.dataset.sourceReference || '';
    });
})();
