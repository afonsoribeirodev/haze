<?php
/* =========================================================
   HAZE — painel (…/painel/)
   Separador Fotos: enviar (várias de uma vez, também do telemóvel),
   arrastar para mudar a ordem, legenda e local, apagar.
   Separador Perfil: nome, @, bio, foto de perfil, links e o botão Seguir.
   Ações (POST, sempre com o token CSRF):
     entrar, sair, perfil (formulário)
     enviar, apagar, ordenar, legenda (pedidos do painel.js, respondem JSON)
   ========================================================= */

declare(strict_types=1);
require __DIR__ . '/../privado/nucleo.php';

ini_set('memory_limit', '384M');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; style-src 'self' https://fonts.googleapis.com 'unsafe-inline'; font-src https://fonts.gstatic.com; script-src 'self'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');

iniciar_sessao();
$erro = '';
$aviso = '';
$acao = (string) ($_POST['acao'] ?? '');
$json = in_array($acao, ['enviar', 'apagar', 'ordenar', 'legenda'], true);

function responder_json(array $dados, int $codigo = 200): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido($_POST['csrf'] ?? null)) {
        if ($json) responder_json(['erro' => 'Sessão expirada. Recarrega a página.'], 403);
        $erro = 'A sessão expirou. Tenta outra vez.';
    } elseif ($acao === 'entrar') {
        $hash = hash_senha();
        if (!$hash) {
            $erro = 'Ainda não há senha definida (corre php privado/definir-senha.php no servidor).';
        } elseif (bloqueado()) {
            $erro = 'Demasiadas tentativas. Espera 15 minutos.';
        } elseif (password_verify((string) ($_POST['senha'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['entrou'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            limpar_falhas();
            header('Location: ./');
            exit;
        } else {
            registar_falha();
            usleep(400000);
            $erro = 'Senha errada.';
        }
    } elseif (!entrou()) {
        if ($json) responder_json(['erro' => 'Tens de entrar primeiro.'], 401);
        $erro = 'Tens de entrar primeiro.';
    } elseif ($acao === 'sair') {
        $_SESSION = [];
        session_destroy();
        header('Location: ./');
        exit;
    } elseif ($acao === 'enviar') {
        $resultado = guardar_foto($_FILES['foto'] ?? []);
        if (is_string($resultado)) responder_json(['erro' => $resultado], 400);
        $lista = ler_lista();
        array_unshift($lista, $resultado);      // as novas ficam primeiro
        gravar_lista($lista);
        responder_json(['ok' => true, 'foto' => $resultado]);
    } elseif ($acao === 'apagar') {
        $id = (string) ($_POST['id'] ?? '');
        $lista = ler_lista();
        $i = array_search($id, array_column($lista, 'id'), true);
        if (!id_valido($id) || $i === false) responder_json(['erro' => 'Essa foto já não existe.'], 404);
        apagar_foto($id);
        array_splice($lista, $i, 1);
        gravar_lista($lista);
        responder_json(['ok' => true, 'total' => count($lista), 'espaco' => espaco_mb()]);
    } elseif ($acao === 'ordenar') {
        // recebe os ids pela nova ordem; só aceita se forem exatamente as mesmas fotos
        $ids = array_values(array_filter((array) ($_POST['ids'] ?? []), 'is_string'));
        $lista = ler_lista();
        $porId = array_column($lista, null, 'id');
        if (count($ids) !== count($lista) || array_diff($ids, array_keys($porId)) || count(array_unique($ids)) !== count($ids)) {
            responder_json(['erro' => 'A lista mudou entretanto. Recarrega a página.'], 409);
        }
        gravar_lista(array_map(fn($id) => $porId[$id], $ids));
        responder_json(['ok' => true]);
    } elseif ($acao === 'legenda') {
        $id = (string) ($_POST['id'] ?? '');
        $lista = ler_lista();
        $i = array_search($id, array_column($lista, 'id'), true);
        if (!id_valido($id) || $i === false) responder_json(['erro' => 'Essa foto já não existe.'], 404);
        $lista[$i]['legenda'] = texto($_POST['legenda'] ?? '', 200);
        $lista[$i]['local'] = texto($_POST['local'] ?? '', 80);
        gravar_lista($lista);
        responder_json(['ok' => true]);
    } elseif ($acao === 'perfil') {
        $atual = ler_perfil();
        $novo = limpar_perfil($_POST, $atual);
        if (is_string($novo)) {
            $erro = $novo;
        } else {
            $ficheiro = $_FILES['avatar'] ?? [];
            if (($ficheiro['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $nome = guardar_avatar($ficheiro, (string) $atual['avatar']);
                if (is_array($nome)) $erro = $nome['erro'];
                else $novo['avatar'] = $nome;
            }
            if (!$erro) {
                gravar_json(PERFIL, $novo);
                header('Location: ./?ver=perfil&gravado=1');
                exit;
            }
        }
        $_GET['ver'] = 'perfil';
    }
}

if (($_GET['gravado'] ?? '') === '1') $aviso = 'Perfil guardado.';

$csrf = htmlspecialchars($_SESSION['csrf'], ENT_QUOTES);
$ver = ($_GET['ver'] ?? '') === 'perfil' ? 'perfil' : 'fotos';
$lista = entrou() ? ler_lista() : [];
$perfil = entrou() ? ler_perfil() : perfil_padrao();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);

// o logótipo: "haze" com o "a" em forma de lente
$logo = 'h<svg class="logo-a" viewBox="-35 -562 644 574" aria-hidden="true" focusable="false"><rect x="472" y="-550" width="112" height="550" fill="currentColor"/><circle cx="287" cy="-275" r="242" fill="none" stroke="currentColor" stroke-width="90"/><g stroke="currentColor" stroke-width="22" stroke-linecap="round" stroke-linejoin="round" fill="none"><polygon points="366,-230 287,-184 208,-230 208,-320 287,-366 366,-321"/><line x1="366" y1="-230" x2="161" y2="-111"/><line x1="287" y1="-184" x2="82" y2="-302"/><line x1="208" y1="-230" x2="208" y2="-466"/><line x1="208" y1="-320" x2="413" y2="-439"/><line x1="287" y1="-366" x2="492" y2="-248"/><line x1="366" y1="-321" x2="366" y2="-84"/></g></svg>ze';

// linhas do formulário dos links (mais 3 vazias para acrescentar)
$linhas = $perfil['links'];
for ($k = 0; $k < 3 && count($linhas) < MAX_LINKS; $k++) $linhas[] = ['rede' => 'instagram', 'url' => '', 'texto' => ''];
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Painel — haze</title>
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../icone-32.png">
    <link rel="icon" type="image/svg+xml" href="../icone.svg">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="painel.css?v=6">
</head>
<body>

<?php if (!entrou()): ?>
    <!-- ENTRAR -->
    <main class="entrar">
        <p class="logo logo-grande"><?= $logo ?></p>
        <p class="entrar-sub">Painel</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="acao" value="entrar">
            <label class="sr-only" for="senha">Senha</label>
            <input type="password" id="senha" name="senha" placeholder="Senha" autocomplete="current-password" required autofocus>
            <button type="submit" class="botao">Entrar</button>
        </form>
        <?php if ($erro): ?><p class="erro" role="alert"><?= $e($erro) ?></p><?php endif; ?>
        <a class="entrar-voltar" href="../">Ver o perfil</a>
    </main>

<?php else: ?>
    <!-- BARRA DE CIMA -->
    <header class="topo">
        <a class="logo" href="./" aria-label="haze — painel"><?= $logo ?></a>
        <nav class="separadores" aria-label="Secções do painel">
            <a href="./" class="<?= $ver === 'fotos' ? 'is-ativo' : '' ?>">Fotos</a>
            <a href="./?ver=perfil" class="<?= $ver === 'perfil' ? 'is-ativo' : '' ?>">Perfil</a>
        </nav>
        <div class="topo-acoes">
            <a class="topo-ver" href="../" target="_blank" rel="noopener">Ver ↗</a>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="acao" value="sair">
                <button type="submit" class="topo-sair">Sair</button>
            </form>
        </div>
    </header>

    <main class="painel" data-csrf="<?= $csrf ?>">
        <?php if ($erro): ?><p class="erro" role="alert"><?= $e($erro) ?></p><?php endif; ?>
        <?php if ($aviso): ?><p class="aviso" role="status"><?= $e($aviso) ?></p><?php endif; ?>

    <?php if ($ver === 'fotos'): ?>
        <!-- NÚMEROS -->
        <p class="numeros"><strong id="n-fotos"><?= count($lista) ?></strong> fotos · <span id="espaco"><?= espaco_mb() ?></span> MB</p>

        <!-- ENVIAR: arrastar ou escolher (no telemóvel abre a galeria) -->
        <label class="enviar" id="zona">
            <input type="file" id="escolher" accept="image/jpeg,image/png,image/webp" multiple>
            <span class="enviar-mais" aria-hidden="true">+</span>
            <strong>Adicionar fotos</strong>
            <span>Arrasta para aqui ou carrega para escolher. JPG, PNG ou WebP, até 20 MB.<br>A localização (GPS) e outros dados escondidos são apagados.</span>
        </label>
        <ul class="progresso" id="progresso" aria-live="polite"></ul>

        <p class="dica" <?= $lista ? '' : 'hidden' ?>>Arrasta as fotos pela pega <span aria-hidden="true">⠿</span> para mudar a ordem. A legenda grava sozinha.</p>
        <p class="vazio" id="vazio" <?= $lista ? 'hidden' : '' ?>>Ainda não há fotos.</p>

        <!-- FOTOS -->
        <ul class="grelha" id="grelha">
            <?php foreach ($lista as $foto): $id = $e($foto['id']); ?>
                <li class="cartao" data-id="<?= $id ?>">
                    <div class="cartao-foto">
                        <img src="../fotos/<?= $id ?>-mini.webp" alt="" loading="lazy" draggable="false" width="<?= (int) $foto['w'] ?>" height="<?= (int) $foto['h'] ?>">
                        <button type="button" class="cartao-pega" aria-label="Arrastar para mudar a ordem">⠿</button>
                        <button type="button" class="cartao-apagar" aria-label="Apagar foto">✕</button>
                    </div>
                    <input type="text" class="cartao-legenda" placeholder="Legenda" maxlength="200" value="<?= $e($foto['legenda'] ?? '') ?>" aria-label="Legenda">
                    <input type="text" class="cartao-local" placeholder="Local (opcional)" maxlength="80" value="<?= $e($foto['local'] ?? '') ?>" aria-label="Local">
                </li>
            <?php endforeach; ?>
        </ul>

    <?php else: ?>
        <!-- PERFIL -->
        <form method="post" enctype="multipart/form-data" class="perfil-form">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="acao" value="perfil">

            <section class="bloco">
                <h2>Foto de perfil</h2>
                <div class="avatar-linha">
                    <img id="avatar-previa" src="<?= $perfil['avatar'] ? '../fotos/' . $e($perfil['avatar']) : '../icone.svg' ?>" alt="" width="96" height="96">
                    <label class="botao botao-claro">
                        <input type="file" name="avatar" id="avatar" accept="image/jpeg,image/png,image/webp" hidden>
                        Escolher foto
                    </label>
                    <span class="nota">É cortada ao centro, em quadrado.</span>
                </div>
            </section>

            <section class="bloco">
                <h2>Sobre ti</h2>
                <label>Nome <input type="text" name="nome" maxlength="60" value="<?= $e($perfil['nome']) ?>" required></label>
                <label>@ <input type="text" name="arroba" maxlength="40" value="<?= $e($perfil['arroba']) ?>" pattern="@?[A-Za-z0-9._]*" placeholder="o.teu.nome"></label>
                <label>Bio <textarea name="bio" maxlength="300" rows="3"><?= $e($perfil['bio']) ?></textarea></label>
            </section>

            <section class="bloco">
                <h2>Links</h2>
                <p class="nota">Aparecem no separador "Links" do perfil. Escolhe com o círculo para onde leva o botão <strong>Seguir</strong>. Deixa o endereço vazio para apagar um link.</p>
                <ol class="links" id="links">
                    <?php foreach ($linhas as $n => $l): ?>
                        <li class="link-linha">
                            <label class="link-seguir" title="O botão Seguir leva a este link">
                                <input type="radio" name="seguir" value="<?= $n ?>" <?= $l['url'] !== '' && $l['url'] === $perfil['seguir'] ? 'checked' : '' ?>>
                                <span class="sr-only">Seguir leva a este link</span>
                            </label>
                            <select name="link_rede[]" aria-label="Rede">
                                <?php foreach (REDES as $chave => $nome): ?>
                                    <option value="<?= $chave ?>" <?= $l['rede'] === $chave ? 'selected' : '' ?>><?= $nome ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="link_url[]" value="<?= $e($l['url']) ?>" placeholder="Endereço (ou email)" aria-label="Endereço">
                            <input type="text" name="link_texto[]" value="<?= $e($l['texto']) ?>" maxlength="60" placeholder="Texto pequeno, ex.: @o.teu.nome" aria-label="Texto pequeno">
                            <span class="link-mover">
                                <button type="button" data-mover="-1" aria-label="Subir">↑</button>
                                <button type="button" data-mover="1" aria-label="Descer">↓</button>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <button type="button" class="botao botao-claro" id="mais-link" <?= count($linhas) >= MAX_LINKS ? 'hidden' : '' ?>>+ Outro link</button>
            </section>

            <div class="gravar">
                <button type="submit" class="botao">Guardar perfil</button>
            </div>
        </form>
    <?php endif; ?>
    </main>

    <p class="toast" id="toast" role="status" aria-live="polite"></p>
    <script src="painel.js?v=2"></script>
<?php endif; ?>

</body>
</html>
