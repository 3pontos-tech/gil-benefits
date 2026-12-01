/*
    Interceptação central dos botões de contato do site. Qualquer <a data-lead-capture>
    abre o modal de captura em vez de navegar. A delegação no document também cobre
    botões renderizados depois (Livewire), sem listener por elemento. O href original
    continua no link: sem JavaScript, a pessoa segue direto para o WhatsApp.
*/
document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0) {
        return;
    }

    // Ctrl/Cmd/Shift/Alt + clique é "abrir em outra aba/janela": segue o link normal.
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const link = event.target instanceof Element ? event.target.closest('a[data-lead-capture]') : null;

    if (!link) {
        return;
    }

    event.preventDefault();

    window.dispatchEvent(new CustomEvent('lead-capture:open', {
        detail: {
            destination: link.href,
            label: link.textContent.trim(),
            page: window.location.pathname,
        },
    }));
});
