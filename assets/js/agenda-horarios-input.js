(() => {
  const minutosPendentes = new WeakMap();
  const horasPendentes = new WeakMap();

  function formatar(campo, exclusao = false, colagem = false) {
    const original = campo.value;
    const cursor = campo.selectionStart ?? original.length;
    let texto = original.replace(/[^\d:]/g, '');
    if (colagem && /^\d{3}$/.test(texto)) texto = `0${texto}`;
    const separador = texto.indexOf(':');
    let horas = separador < 0 ? texto.slice(0, 2) : texto.slice(0, separador).replace(/:/g, '').slice(0, 2);
    let minutos = separador < 0 ? texto.slice(2) : texto.slice(separador + 1).replace(/:/g, '');
    minutos = minutos.slice(0, 2);

    const horaComZero = !exclusao && horas.length === 1 && (separador >= 0 || Number(horas) > 2);
    if (horaComZero) horas = horas.padStart(2, '0');
    const minutoComZero = minutos.length === 1 && !exclusao && horas.length === 2;
    if (minutoComZero) minutos = minutos.padStart(2, '0');

    const mostrarSeparador = (separador >= 0 || horas.length === 2) && (!exclusao || horas || minutos);
    const formatado = horas + (mostrarSeparador ? ':' : '') + minutos;
    const anterior = original.slice(0, cursor);
    const separadorAnterior = anterior.includes(':');
    const digitosAntes = anterior.replace(/\D/g, '').length;
    let novaPosicao;
    if (separadorAnterior || (separador < 0 && digitosAntes > 2)) {
      const digitosMinuto = separadorAnterior
        ? anterior.slice(anterior.indexOf(':') + 1).replace(/\D/g, '').length
        : digitosAntes - 2;
      novaPosicao = horas.length + 1 + digitosMinuto + (minutoComZero && digitosMinuto ? 1 : 0);
    } else {
      novaPosicao = digitosAntes + (horaComZero && digitosAntes ? 1 : 0);
      if (cursor === original.length && mostrarSeparador && !minutos) novaPosicao = formatado.length;
    }

    campo.value = formatado;
    campo.setSelectionRange(Math.min(novaPosicao, formatado.length), Math.min(novaPosicao, formatado.length));
    return { minutoComZero, horaComZero };
  }

  document.querySelectorAll('[data-horario-24]').forEach(campo => {
    campo.addEventListener('beforeinput', evento => {
      if (evento.inputType === 'deleteContentBackward' && campo.selectionStart === 3
          && campo.selectionEnd === 3 && campo.value[2] === ':') {
        evento.preventDefault();
        campo.setRangeText('', 1, 2, 'end');
        campo.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'deleteContentBackward' }));
        return;
      }
      if (evento.inputType === 'deleteContentForward' && campo.selectionStart === 2
          && campo.selectionEnd === 2 && campo.value[2] === ':' && campo.value.length > 3) {
        evento.preventDefault();
        campo.setRangeText('', 3, 4, 'end');
        campo.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'deleteContentForward' }));
        return;
      }
      if (evento.inputType !== 'insertText' || !/^\d$/.test(evento.data || '')
          || campo.selectionStart !== campo.selectionEnd) return;

      const posicao = campo.selectionStart;
      if (horasPendentes.get(campo) === campo.value && posicao === 2) {
        evento.preventDefault();
        campo.value = campo.value[1] + evento.data + campo.value.slice(2);
        campo.setSelectionRange(3, 3);
      } else if (minutosPendentes.get(campo) === campo.value && posicao === 5) {
        evento.preventDefault();
        campo.value = campo.value.slice(0, 3) + campo.value[4] + evento.data;
        campo.setSelectionRange(5, 5);
      } else if (/^\d{2}:\d{2}$/.test(campo.value) && posicao < 5) {
        evento.preventDefault();
        const indice = posicao === 2 ? 3 : posicao;
        campo.setRangeText(evento.data, indice, indice + 1, 'end');
      } else {
        return;
      }
      minutosPendentes.delete(campo);
      horasPendentes.delete(campo);
      campo.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'insertReplacementText', data: evento.data }));
    });

    campo.addEventListener('input', evento => {
      const tipo = evento.inputType || '';
      const { minutoComZero, horaComZero } = formatar(campo, tipo.startsWith('delete'), tipo === 'insertFromPaste');
      if (minutoComZero && evento.inputType === 'insertText') minutosPendentes.set(campo, campo.value);
      else minutosPendentes.delete(campo);
      if (horaComZero && evento.inputType === 'insertText' && campo.selectionStart === 2) horasPendentes.set(campo, campo.value);
      else horasPendentes.delete(campo);
    });
    campo.addEventListener('change', () => {
      const anterior = campo.value;
      formatar(campo);
      minutosPendentes.delete(campo);
      horasPendentes.delete(campo);
      if (campo.value !== anterior) campo.dispatchEvent(new Event('input', { bubbles: true }));
    });
    campo.addEventListener('blur', () => {
      minutosPendentes.delete(campo);
      horasPendentes.delete(campo);
    });
  });
})();
