<?php
/* =========================================================
   HAZE — funções do painel (sessão, senha, fotos, perfil)
   Esta pasta (privado/) NUNCA pode ser servida pelo servidor:
   - Apache/XAMPP: privado/.htaccess nega tudo
   - nginx: location /privado/ { deny all; }
   ========================================================= */

declare(strict_types=1);

const PASTA_PERFIL = __DIR__ . '/..';
const PASTA_FOTOS = PASTA_PERFIL . '/fotos';
const LISTA = PASTA_FOTOS . '/lista.json';        // fotos: [{id, w, h, legenda, local}]
const PERFIL = PASTA_FOTOS . '/perfil.json';      // nome, @, bio, foto de perfil, links
const CONFIG = __DIR__ . '/config.php';           // criado por definir-senha.php (fora do git)
const TENTATIVAS = __DIR__ . '/tentativas.json';  // falhas de login por IP (fora do git)

const MAX_TENTATIVAS = 5;           // falhas seguidas permitidas…
const JANELA_TENTATIVAS = 900;      // …em 15 minutos
const MAX_BYTES = 20 * 1024 * 1024; // 20 MB por foto
const LADO_GRANDE = 2048;           // foto em grande: lado maior em px
const LADO_MINI = 900;              // mosaico
const LADO_AVATAR = 480;            // foto de perfil (quadrada)
const MAX_LINKS = 12;

/* Redes que se podem escolher para os links (o ícone é escolhido no perfil.js) */
const REDES = [
    'instagram' => 'Instagram',
    'tiktok' => 'TikTok',
    'youtube' => 'YouTube',
    'x' => 'X (Twitter)',
    'snapchat' => 'Snapchat',
    'threads' => 'Threads',
    'facebook' => 'Facebook',
    'linkedin' => 'LinkedIn',
    'github' => 'GitHub',
    'spotify' => 'Spotify',
    'tidal' => 'Tidal',
    'pinterest' => 'Pinterest',
    'whatsapp' => 'WhatsApp',
    'bump' => 'Bump',
    'site' => 'Site',
    'email' => 'Email',
    'outro' => 'Outro link',
];

/* ─── Sessão, CSRF e tentativas ─── */

function iniciar_sessao(): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('haze_sessao');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}

function entrou(): bool
{
    return !empty($_SESSION['entrou']);
}

function csrf_valido(?string $token): bool
{
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

/* IP real (atrás do Cloudflare vem neste cabeçalho) */
function ip_cliente(): string
{
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '?';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '?';
}

function ler_tentativas(): array
{
    if (!is_file(TENTATIVAS)) return [];
    $dados = json_decode((string) file_get_contents(TENTATIVAS), true);
    return is_array($dados) ? $dados : [];
}

function bloqueado(): bool
{
    $t = ler_tentativas()[ip_cliente()] ?? null;
    return $t && $t['n'] >= MAX_TENTATIVAS && (time() - $t['desde']) < JANELA_TENTATIVAS;
}

function registar_falha(): void
{
    $todas = ler_tentativas();
    $agora = time();
    foreach ($todas as $ip => $t) {
        if ($agora - $t['desde'] >= JANELA_TENTATIVAS) unset($todas[$ip]);
    }
    $ip = ip_cliente();
    $todas[$ip] = ['n' => ($todas[$ip]['n'] ?? 0) + 1, 'desde' => $todas[$ip]['desde'] ?? $agora];
    file_put_contents(TENTATIVAS, json_encode($todas), LOCK_EX);
}

function limpar_falhas(): void
{
    $todas = ler_tentativas();
    unset($todas[ip_cliente()]);
    file_put_contents(TENTATIVAS, json_encode($todas), LOCK_EX);
}

function hash_senha(): ?string
{
    if (!is_file(CONFIG)) return null;
    $config = require CONFIG;
    return is_array($config) && !empty($config['senha_hash']) ? $config['senha_hash'] : null;
}

/* ─── Ficheiros JSON ─── */

function ler_json(string $ficheiro, array $padrao = []): array
{
    if (!is_file($ficheiro)) return $padrao;
    $dados = json_decode((string) file_get_contents($ficheiro), true);
    return is_array($dados) ? $dados : $padrao;
}

function gravar_json(string $ficheiro, array $dados): void
{
    if (!is_dir(PASTA_FOTOS)) mkdir(PASTA_FOTOS, 0775, true);
    file_put_contents($ficheiro, json_encode($dados, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function ler_lista(): array
{
    return array_values(ler_json(LISTA));
}

function gravar_lista(array $lista): void
{
    gravar_json(LISTA, array_values($lista));
}

function id_valido(string $id): bool
{
    return (bool) preg_match('/^[a-f0-9]{24}$/', $id);
}

/* Corta texto ao tamanho máximo e tira espaços e caracteres de controlo */
function texto(mixed $v, int $max): string
{
    $v = trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', (string) $v) ?? '');
    return mb_substr($v, 0, $max);
}

/* ─── Perfil ─── */

function perfil_padrao(): array
{
    return [
        'nome' => 'O teu nome',
        'arroba' => 'o.teu.nome',
        'bio' => 'Uma frase sobre ti.',
        'avatar' => '',
        'seguir' => '',
        'links' => [],
    ];
}

function ler_perfil(): array
{
    return array_merge(perfil_padrao(), ler_json(PERFIL));
}

/* Só aceita endereços web (http/https) e de email (mailto:) */
function url_valido(string $url): bool
{
    if (str_starts_with($url, 'mailto:')) {
        return (bool) filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL);
    }
    return (bool) filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url);
}

/* Limpa o que vem do formulário do perfil. Devolve o perfil ou uma mensagem de erro. */
function limpar_perfil(array $post, array $atual): array|string
{
    $perfil = $atual;
    $perfil['nome'] = texto($post['nome'] ?? '', 60) ?: $atual['nome'];
    $arroba = strtolower(ltrim(texto($post['arroba'] ?? '', 40), '@'));
    if ($arroba !== '' && !preg_match('/^[a-z0-9._]+$/', $arroba)) {
        return 'O @ só pode ter letras, números, pontos e _.';
    }
    $perfil['arroba'] = $arroba;
    $perfil['bio'] = texto($post['bio'] ?? '', 300);

    $links = [];
    $seguir = '';
    $linhaSeguir = (int) ($post['seguir'] ?? -1); // número da linha escolhida no formulário
    $redes = array_values((array) ($post['link_rede'] ?? []));
    $urls = array_values((array) ($post['link_url'] ?? []));
    $textos = array_values((array) ($post['link_texto'] ?? []));
    foreach ($redes as $i => $rede) {
        $rede = (string) $rede;
        $url = texto($urls[$i] ?? '', 500);
        if ($url === '') continue;
        $rede = array_key_exists($rede, REDES) ? $rede : 'outro';
        // email escrito sem "mailto:"
        if ($rede === 'email' && !str_starts_with($url, 'mailto:')) $url = 'mailto:' . $url;
        // endereço escrito sem "https://"
        if (!str_starts_with($url, 'mailto:') && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
        if (!url_valido($url)) return 'Este link não parece válido: ' . $url;
        $links[] = ['rede' => $rede, 'url' => $url, 'texto' => texto($textos[$i] ?? '', 60)];
        if ($i === $linhaSeguir) $seguir = $url;
        if (count($links) >= MAX_LINKS) break;
    }
    $perfil['links'] = $links;

    // o botão "Seguir" leva ao link escolhido; sem escolha, ao primeiro
    $perfil['seguir'] = $seguir ?: ($links[0]['url'] ?? '');
    return $perfil;
}

/* ─── Imagens ─── */

/* Abre a imagem enviada (só JPG, PNG ou WebP verdadeiros) e endireita-a */
function abrir_imagem(array $ficheiro): \GdImage|string
{
    if (($ficheiro['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return 'O envio falhou.';
    if ($ficheiro['size'] > MAX_BYTES) return 'A foto tem mais de 20 MB.';
    if (!is_uploaded_file($ficheiro['tmp_name'])) return 'Ficheiro inválido.';

    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($ficheiro['tmp_name']);
    $img = match ($tipo) {
        'image/jpeg' => @imagecreatefromjpeg($ficheiro['tmp_name']),
        'image/png' => @imagecreatefrompng($ficheiro['tmp_name']),
        'image/webp' => @imagecreatefromwebp($ficheiro['tmp_name']),
        default => false,
    };
    if (!$img) return 'Só aceito fotos JPG, PNG ou WebP.';

    // fotos do telemóvel vêm deitadas com uma etiqueta de rotação: endireita
    if ($tipo === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($ficheiro['tmp_name']);
        $rodar = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
        if ($rodar) $img = imagerotate($img, $rodar, 0);
    }
    return $img;
}

/* Reduz a imagem. Ao reescrever a imagem com o GD perdem-se TODOS os
   dados escondidos (EXIF), incluindo o GPS. */
function redimensionar(\GdImage $img, int $lado): \GdImage
{
    $w = imagesx($img);
    $h = imagesy($img);
    $escala = min(1, $lado / max($w, $h));
    if ($escala >= 1) return $img;
    $nw = max(1, (int) round($w * $escala));
    $nh = max(1, (int) round($h * $escala));
    $nova = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($nova, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $nova;
}

/* Recebe um ficheiro enviado e devolve a entrada da lista, ou uma mensagem de erro */
function guardar_foto(array $ficheiro): array|string
{
    $img = abrir_imagem($ficheiro);
    if (is_string($img)) return $img;

    $id = bin2hex(random_bytes(12));
    $grande = redimensionar($img, LADO_GRANDE);
    $mini = redimensionar($img, LADO_MINI);
    if (!is_dir(PASTA_FOTOS)) mkdir(PASTA_FOTOS, 0775, true);
    imagewebp($grande, PASTA_FOTOS . "/$id.webp", 84);
    imagewebp($mini, PASTA_FOTOS . "/$id-mini.webp", 78);

    return ['id' => $id, 'w' => imagesx($mini), 'h' => imagesy($mini), 'legenda' => '', 'local' => ''];
}

function apagar_foto(string $id): void
{
    foreach (["$id.webp", "$id-mini.webp"] as $f) {
        $caminho = PASTA_FOTOS . "/$f";
        if (is_file($caminho)) unlink($caminho);
    }
}

/* Foto de perfil: corta ao centro em quadrado e guarda com nome novo
   (assim o navegador não mostra a antiga da memória). Devolve o nome. */
function guardar_avatar(array $ficheiro, string $antigo): string|array
{
    $img = abrir_imagem($ficheiro);
    if (is_string($img)) return ['erro' => $img];
    $w = imagesx($img);
    $h = imagesy($img);
    $lado = min($w, $h);
    $quadrada = imagecreatetruecolor(LADO_AVATAR, LADO_AVATAR);
    imagecopyresampled($quadrada, $img, 0, 0, intdiv($w - $lado, 2), intdiv($h - $lado, 2), LADO_AVATAR, LADO_AVATAR, $lado, $lado);
    $nome = 'avatar-' . bin2hex(random_bytes(6)) . '.webp';
    if (!is_dir(PASTA_FOTOS)) mkdir(PASTA_FOTOS, 0775, true);
    imagewebp($quadrada, PASTA_FOTOS . "/$nome", 86);
    if (preg_match('/^avatar-[a-f0-9]{12}\.webp$/', $antigo) && is_file(PASTA_FOTOS . "/$antigo")) {
        unlink(PASTA_FOTOS . "/$antigo");
    }
    return $nome;
}

/* Espaço ocupado pelas fotos, em MB */
function espaco_mb(): float
{
    $total = 0;
    foreach (glob(PASTA_FOTOS . '/*.webp') ?: [] as $f) $total += filesize($f);
    return round($total / 1048576, 1);
}
