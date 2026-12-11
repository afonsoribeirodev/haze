/* =========================================================
   HAZE — página do perfil
   Lê do painel:
     fotos/perfil.json — nome, @, bio, foto de perfil, links, Seguir
     fotos/lista.json  — fotos: [{id, w, h, legenda, local}]
   Cada foto tem duas versões: fotos/<id>-mini.webp (mosaico)
   e fotos/<id>.webp (em grande).
   ========================================================= */

(() => {
    'use strict';

    const mosaico = document.getElementById('mosaico');
    const vazio = document.getElementById('vazio');
    const visor = document.getElementById('visor');
    const visorImg = document.getElementById('visor-img');
    const contador = document.getElementById('visor-contador');
    const legenda = document.getElementById('visor-legenda');
    const aviso = document.getElementById('aviso');
    let fotos = [];
    let atual = 0;

    const PADRAO = { nome: 'O teu nome', arroba: '', bio: '', avatar: '', seguir: '', links: [] };

    /* ícone e nome de cada rede (Font Awesome; a Bump e o Tidal têm imagem própria) */
    const REDES = {
        instagram: ['fa-brands fa-instagram', 'Instagram'],
        tiktok: ['fa-brands fa-tiktok', 'TikTok'],
        youtube: ['fa-brands fa-youtube', 'YouTube'],
        x: ['fa-brands fa-x-twitter', 'X (Twitter)'],
        snapchat: ['fa-brands fa-snapchat', 'Snapchat'],
        threads: ['fa-brands fa-threads', 'Threads'],
        facebook: ['fa-brands fa-facebook', 'Facebook'],
        linkedin: ['fa-brands fa-linkedin', 'LinkedIn'],
        github: ['fa-brands fa-github', 'GitHub'],
        spotify: ['fa-brands fa-spotify', 'Spotify'],
        tidal: ['', 'Tidal'],
        pinterest: ['fa-brands fa-pinterest', 'Pinterest'],
        whatsapp: ['fa-brands fa-whatsapp', 'WhatsApp'],
        bump: ['', 'Bump'],
        site: ['fa-solid fa-globe', 'Site'],
        email: ['fa-regular fa-envelope', 'Email'],
        outro: ['fa-solid fa-link', 'Link'],
    };

    /* só deixa passar links web e de email (o painel já valida, isto é segurança extra) */
    const seguro = url => /^(https?:\/\/|mailto:)/i.test(url || '') ? url : '#';
    const semEsquema = url => url.replace(/^mailto:/i, '').replace(/^https?:\/\/(www\.)?/i, '').replace(/\/$/, '');

    /* ─── Perfil ─── */
    function mostrarPerfil(p) {
        const perfil = { ...PADRAO, ...p };
        const avatar = perfil.avatar ? `fotos/${perfil.avatar}` : 'icone.svg';
        const arroba = perfil.arroba ? `@${perfil.arroba}` : '';

        document.querySelectorAll('[data-perfil="nome"]').forEach(el => { el.textContent = perfil.nome; });
        document.querySelectorAll('[data-perfil="arroba"]').forEach(el => { el.textContent = arroba; el.hidden = !arroba; });
        document.querySelectorAll('[data-perfil="arroba-curta"]').forEach(el => { el.textContent = perfil.arroba || perfil.nome; });
        document.querySelectorAll('[data-perfil="bio"]').forEach(el => { el.textContent = perfil.bio; el.hidden = !perfil.bio; });
        document.querySelectorAll('[data-perfil="avatar"]').forEach(el => { el.src = avatar; });
        document.querySelector('.perfil-avatar').alt = perfil.nome;
        document.title = arroba ? `${perfil.nome} (${arroba}) · haze` : `${perfil.nome} · haze`;
        const desc = document.querySelector('meta[name="description"]');
        if (desc && perfil.bio) desc.content = perfil.bio;

        // botão Seguir
        const seguir = document.getElementById('botao-seguir');
        seguir.hidden = !perfil.seguir;
        seguir.href = seguro(perfil.seguir);

        // o primeiro link do tipo "site" aparece ao lado do número de fotos
        const site = perfil.links.find(l => l.rede === 'site');
        document.getElementById('site-sep').hidden = !site;
        if (site) {
            const a = document.getElementById('site-link');
            a.href = seguro(site.url);
            a.textContent = semEsquema(site.url);
        }

        // separador Links
        const lista = document.getElementById('links');
        lista.textContent = '';
        perfil.links.forEach(l => {
            const [icone, nome] = REDES[l.rede] || REDES.outro;
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = seguro(l.url);
            if (!/^mailto:/i.test(l.url)) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
            if (l.rede === 'bump' || l.rede === 'tidal') {
                const img = document.createElement('img');
                img.src = l.rede + '.svg'; img.alt = ''; img.width = 22; img.height = 22;
                a.appendChild(img);
            } else {
                const i = document.createElement('i');
                i.className = icone;
                i.setAttribute('aria-hidden', 'true');
                a.appendChild(i);
            }
            const span = document.createElement('span');
            span.textContent = nome;
            const small = document.createElement('small');
            small.textContent = l.texto || semEsquema(l.url);
            span.appendChild(small);
            a.appendChild(span);
            li.appendChild(a);
            lista.appendChild(li);
        });
        document.getElementById('links-vazio').hidden = perfil.links.length > 0;

        document.querySelector('.perfil').classList.remove('a-carregar');
    }

    /* ─── Mosaico ─── */
    function desenhar() {
        mosaico.textContent = '';
        vazio.hidden = fotos.length > 0;
        document.getElementById('n-fotos').textContent = fotos.length;
        fotos.forEach((foto, i) => {
            const botao = document.createElement('button');
            botao.type = 'button';
            botao.className = 'mosaico-foto';
            botao.setAttribute('aria-label', foto.legenda ? `Abrir foto: ${foto.legenda}` : `Abrir foto ${i + 1} de ${fotos.length}`);
            const img = document.createElement('img');
            img.src = `fotos/${foto.id}-mini.webp`;
            img.alt = foto.legenda || '';
            img.width = foto.w;
            img.height = foto.h;
            img.loading = i < 6 ? 'eager' : 'lazy';
            img.decoding = 'async';
            img.addEventListener('load', () => img.classList.add('is-carregada'), { once: true });
            if (img.complete) img.classList.add('is-carregada');
            botao.appendChild(img);
            botao.addEventListener('click', () => abrir(i));
            mosaico.appendChild(botao);
        });
    }

    /* ─── Foto em grande (com legenda e local) ─── */
    function mostrar(i) {
        atual = (i + fotos.length) % fotos.length;
        const foto = fotos[atual];
        visorImg.src = `fotos/${foto.id}.webp`;
        visorImg.alt = foto.legenda || '';
        legenda.textContent = [foto.legenda, foto.local].filter(Boolean).join(' · ');
        legenda.hidden = !legenda.textContent;
        contador.textContent = `${atual + 1} / ${fotos.length}`;
    }

    function abrir(i) {
        mostrar(i);
        visor.showModal();
    }

    document.getElementById('visor-fechar').addEventListener('click', () => visor.close());
    document.getElementById('visor-anterior').addEventListener('click', () => mostrar(atual - 1));
    document.getElementById('visor-seguinte').addEventListener('click', () => mostrar(atual + 1));
    visor.addEventListener('click', e => { if (e.target === visor) visor.close(); });

    document.addEventListener('keydown', e => {
        if (!visor.open) return;
        if (e.key === 'ArrowLeft') mostrar(atual - 1);
        if (e.key === 'ArrowRight') mostrar(atual + 1);
    });

    let inicioX = null;
    visor.addEventListener('touchstart', e => { inicioX = e.touches[0].clientX; }, { passive: true });
    visor.addEventListener('touchend', e => {
        if (inicioX === null) return;
        const dx = e.changedTouches[0].clientX - inicioX;
        if (Math.abs(dx) > 50) mostrar(atual + (dx < 0 ? 1 : -1));
        inicioX = null;
    }, { passive: true });

    /* ─── Separadores Fotos / Links ─── */
    document.querySelectorAll('[data-separador]').forEach(botao => {
        botao.addEventListener('click', () => {
            const qual = botao.dataset.separador;
            document.querySelectorAll('[data-separador]').forEach(b => {
                const ativo = b === botao;
                b.classList.toggle('is-ativo', ativo);
                b.setAttribute('aria-pressed', String(ativo));
            });
            document.getElementById('painel-fotos').hidden = qual !== 'fotos';
            document.getElementById('painel-links').hidden = qual !== 'links';
        });
    });

    /* ─── Partilhar: menu do telemóvel ou copiar o link ─── */
    let tempoAviso = null;
    function avisar(texto) {
        aviso.textContent = texto;
        aviso.classList.add('is-visivel');
        clearTimeout(tempoAviso);
        tempoAviso = setTimeout(() => aviso.classList.remove('is-visivel'), 2200);
    }

    document.querySelectorAll('[data-partilhar]').forEach(botao => {
        botao.addEventListener('click', async () => {
            const url = location.origin + location.pathname;
            if (navigator.share) {
                try { await navigator.share({ title: document.title, url }); } catch { /* cancelado */ }
                return;
            }
            try {
                await navigator.clipboard.writeText(url);
                avisar('Link copiado');
            } catch {
                avisar(url);
            }
        });
    });

    /* ─── Barra: mostra a foto pequena quando o perfil sai do ecrã ─── */
    const barra = document.querySelector('.barra');
    new IntersectionObserver(([e]) => barra.classList.toggle('is-descida', !e.isIntersecting), {
        rootMargin: '-58px 0px 0px 0px',
    }).observe(document.querySelector('.perfil-avatar'));

    document.getElementById('ano').textContent = new Date().getFullYear();

    /* ─── Carregar ─── */
    const ler = ficheiro => fetch(`fotos/${ficheiro}?t=${Date.now()}`)
        .then(r => (r.ok ? r.json() : null))
        .catch(() => null);

    ler('perfil.json').then(p => mostrarPerfil(p && typeof p === 'object' ? p : {}));
    ler('lista.json').then(lista => {
        fotos = Array.isArray(lista) ? lista : [];
        desenhar();
    });
})();
