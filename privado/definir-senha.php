<?php
/* =========================================================
   Define (ou muda) a senha do painel do haze.
   Corre no terminal, NÃO pelo navegador:
       php privado/definir-senha.php
   Pede a senha duas vezes e grava só o hash em privado/config.php.
   ========================================================= */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function pedir(string $texto): string
{
    echo $texto;
    // esconde o que se escreve (Linux/macOS); no Windows aparece no ecrã
    $esconder = DIRECTORY_SEPARATOR === '/' && @shell_exec('stty -echo 2>/dev/null') !== null;
    $linha = trim((string) fgets(STDIN));
    if ($esconder) {
        @shell_exec('stty echo 2>/dev/null');
        echo PHP_EOL;
    }
    return $linha;
}

$senha = pedir('Nova senha do painel (mínimo 10 caracteres): ');
if (mb_strlen($senha) < 10) {
    fwrite(STDERR, "Senha curta demais.\n");
    exit(1);
}
if (pedir('Repete a senha: ') !== $senha) {
    fwrite(STDERR, "As senhas não são iguais.\n");
    exit(1);
}

$hash = password_hash($senha, PASSWORD_DEFAULT);
$conteudo = "<?php\n// Gerado por definir-senha.php — não pôr no git\nreturn ['senha_hash' => " . var_export($hash, true) . "];\n";
file_put_contents(__DIR__ . '/config.php', $conteudo, LOCK_EX);
@chmod(__DIR__ . '/config.php', 0640);
echo "Senha guardada.\n";
