/* =========================================================
   HAZE — painel
   Fotos: enviar (uma de cada vez, com progresso), arrastar pela
   pega para mudar a ordem (rato e dedo), legenda que grava sozinha,
   apagar sem recarregar.
   Perfil: pré-visualizar a foto de perfil, acrescentar e ordenar links.
   ========================================================= */

(() => {
    'use strict';

    const painel = document.querySelector('.painel');
    if (!painel) return;
    const csrf = painel.dataset.csrf;
    const toast = document.getElementById('toast');

    /* ─── Aviso pequeno em baixo ─── */
    let tempoToast = null;
    function avisar(texto, erro = false) {
        toast.textContent = texto;
        toast.classList.toggle('is-erro', erro);
        toast.classList.add('is-visivel');
        clearTimeout(tempoToast);
        tempoToast = setTimeout(() => toast.classList.remove('is-visivel'), 2400);
    }

    /* Pedido POST ao painel; devolve o JSON ou lança erro com a mensagem */
    async function pedir(acao, campos = {}) {
        const dados = new FormData();
        dados.append('csrf', csrf);
        dados.append('acao', acao);
        for (const [k, v] of Object.entries(campos)) {
            if (Array.isArray(v)) v.forEach(x => dados.append(`${k}[]`, x));
            else dados.append(k, v);
        }
        const r = await fetch('./', { method: 'POST', body: dados, credentials: 'same-origin' });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) throw new Error(j.erro || `Erro ${r.status}`);
        return j;
    }

    /* ══════════════ FOTOS ══════════════ */
    const zona = document.getElementById('zona');
    const grelha = document.getElementById('grelha');

    if (zona) {
        const escolher = document.getElementById('escolher');
        const progresso = document.getElementById('progresso');

        async function enviarUma(ficheiro) {
            const li = document.createElement('li');
            li.textContent = `${ficheiro.name} — a enviar…`;
            progresso.appendChild(li);
            try {
                await pedir('enviar', { foto: ficheiro });
                li.textContent = `${ficheiro.name} — feito`;
                li.className = 'is-ok';
                return true;
            } catch (e) {
                li.textContent = `${ficheiro.name} — ${e.message}`;
                li.className = 'is-erro';
                return false;
            }
        }

        async function enviar(ficheiros) {
            const lista = [...ficheiros];
            if (!lista.length) return;
            zona.classList.add('is-a-enviar');
            let algum = false;
            // uma de cada vez: o servidor não se engasga com 20 fotos ao mesmo tempo
            for (const f of lista) algum = (await enviarUma(f)) || algum;
            zona.classList.remove('is-a-enviar');
            if (algum) setTimeout(() => location.reload(), 700);
        }

        escolher.addEventListener('change', () => enviar(escolher.files));
        ['dragenter', 'dragover'].forEach(ev => zona.addEventListener(ev, e => {
            e.preventDefault();
            zona.classList.add('is-por-cima');
        }));
        ['dragleave', 'drop'].forEach(ev => zona.addEventListener(ev, e => {
            e.preventDefault();
            zona.classList.remove('is-por-cima');
        }));
        zona.addEventListener('drop', e => enviar(e.dataTransfer.files));
    }

    if (grelha) {
        /* ─── Apagar ─── */
        grelha.addEventListener('click', async e => {
            const botao = e.target.closest('.cartao-apagar');
            if (!botao) return;
            const cartao = botao.closest('.cartao');
            if (!confirm('Apagar esta foto? Não dá para desfazer.')) return;
            try {
                const j = await pedir('apagar', { id: cartao.dataset.id });
                cartao.remove();
                document.getElementById('n-fotos').textContent = j.total;
                document.getElementById('espaco').textContent = j.espaco;
                document.getElementById('vazio').hidden = j.total > 0;
                avisar('Foto apagada');
            } catch (err) {
                avisar(err.message, true);
            }
        });

        /* ─── Legenda e local: gravam sozinhos ao sair do campo ─── */
        grelha.addEventListener('change', async e => {
            if (!e.target.matches('.cartao-legenda, .cartao-local')) return;
            const cartao = e.target.closest('.cartao');
            try {
                await pedir('legenda', {
                    id: cartao.dataset.id,
                    legenda: cartao.querySelector('.cartao-legenda').value,
                    local: cartao.querySelector('.cartao-local').value,
                });
                avisar('Legenda guardada');
            } catch (err) {
                avisar(err.message, true);
            }
        });

        /* ─── Arrastar pela pega para mudar a ordem (rato e dedo) ─── */
        let aArrastar = null;
        let ordemAntes = '';
        const ids = () => [...grelha.children].map(c => c.dataset.id);

        grelha.addEventListener('pointerdown', e => {
            const pega = e.target.closest('.cartao-pega');
            if (!pega) return;
            e.preventDefault();
            aArrastar = pega.closest('.cartao');
            aArrastar.classList.add('is-a-arrastar');
            grelha.classList.add('is-a-ordenar');
            ordemAntes = ids().join();
            pega.setPointerCapture(e.pointerId);
        });

        grelha.addEventListener('pointermove', e => {
            if (!aArrastar) return;
            const debaixo = document.elementFromPoint(e.clientX, e.clientY)?.closest('.cartao');
            if (!debaixo || debaixo === aArrastar) return;
            const r = debaixo.getBoundingClientRect();
            // metade esquerda/de cima do cartão: fica antes; senão, depois
            const antes = (e.clientX - r.left) / r.width < 0.5;
            grelha.insertBefore(aArrastar, antes ? debaixo : debaixo.nextSibling);
        });

        async function largar() {
            if (!aArrastar) return;
            aArrastar.classList.remove('is-a-arrastar');
            grelha.classList.remove('is-a-ordenar');
            aArrastar = null;
            if (ids().join() === ordemAntes) return;
            try {
                await pedir('ordenar', { ids: ids() });
                avisar('Ordem guardada');
            } catch (err) {
                avisar(err.message, true);
            }
        }
        grelha.addEventListener('pointerup', largar);
        grelha.addEventListener('pointercancel', largar);

        /* Teclado: com a pega em foco, setas mudam a foto de lugar */
        grelha.addEventListener('keydown', async e => {
            const pega = e.target.closest('.cartao-pega');
            if (!pega || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) return;
            e.preventDefault();
            const cartao = pega.closest('.cartao');
            const tras = e.key === 'ArrowLeft' || e.key === 'ArrowUp';
            const vizinho = tras ? cartao.previousElementSibling : cartao.nextElementSibling;
            if (!vizinho) return;
            grelha.insertBefore(cartao, tras ? vizinho : vizinho.nextSibling);
            pega.focus();
            try { await pedir('ordenar', { ids: ids() }); } catch (err) { avisar(err.message, true); }
        });
    }

    /* ══════════════ PERFIL ══════════════ */
    const avatar = document.getElementById('avatar');
    if (avatar) {
        avatar.addEventListener('change', () => {
            const f = avatar.files[0];
            if (f) document.getElementById('avatar-previa').src = URL.createObjectURL(f);
        });
    }

    const links = document.getElementById('links');
    if (links) {
        // os círculos do "Seguir" dizem o número da linha: renumera depois de mexer
        const numerar = () => [...links.children].forEach((li, i) => { li.querySelector('[name="seguir"]').value = i; });

        links.addEventListener('click', e => {
            const b = e.target.closest('[data-mover]');
            if (!b) return;
            const li = b.closest('li');
            if (b.dataset.mover === '-1' && li.previousElementSibling) links.insertBefore(li, li.previousElementSibling);
            if (b.dataset.mover === '1' && li.nextElementSibling) links.insertBefore(li.nextElementSibling, li);
            numerar();
        });

        const mais = document.getElementById('mais-link');
        mais.addEventListener('click', () => {
            const nova = links.lastElementChild.cloneNode(true);
            nova.querySelectorAll('input[type="text"]').forEach(i => { i.value = ''; });
            nova.querySelector('[name="seguir"]').checked = false;
            links.appendChild(nova);
            numerar();
            nova.querySelector('input[type="text"]').focus();
            if (links.children.length >= 12) mais.hidden = true;
        });
    }
})();
