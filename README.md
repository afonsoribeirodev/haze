# haze

Uma página de perfil com as tuas fotos e redes sociais, ao estilo dos perfis do VSCO, que alojas no teu próprio servidor. Tem um painel com senha para gerires tudo sem mexer no código.

- **Perfil:** foto de perfil, nome, @, bio, botão "Seguir" e "Partilhar".
- **Fotos:** mosaico de 3 colunas (2 no telemóvel). Ao abrir uma foto, vês a legenda e o local e passas para a seguinte com as setas ou com o dedo.
- **Links:** Instagram, TikTok, YouTube, X, GitHub, email e outros, em cartões.
- **Painel** (`/painel/`):
  - enviar várias fotos de uma vez, também do telemóvel;
  - arrastar para mudar a ordem;
  - escrever legendas;
  - editar o perfil e os links.
- **Sem base de dados:** tudo fica em ficheiros JSON na pasta `fotos/`.

## Privacidade e segurança

- As fotos são gravadas de novo em WebP. Assim perdem os dados escondidos (EXIF), incluindo a **localização GPS**.
- Só aceita fotos JPG, PNG e WebP verdadeiras. O tipo é confirmado pelo conteúdo do ficheiro, não pelo nome.
- A senha fica guardada só como hash (`password_hash`). Depois de 5 tentativas erradas, bloqueia durante 15 minutos.
- Todas as ações do painel têm proteção CSRF. A sessão usa cookies `HttpOnly` e `SameSite=Strict`.
- A pasta `privado/` nunca é servida pelo servidor web, e na pasta `fotos/` nunca corre PHP.

## Do que precisas

- PHP 8.0 ou mais recente, com as extensões **GD** (com WebP), **fileinfo** e, de preferência, **exif**.
- nginx (há um exemplo em `servidor/nginx.conf`) ou Apache (os ficheiros `.htaccess` já vêm prontos).

## Instalar

1. Copia esta pasta para o servidor, por exemplo para `/var/www/haze`.
2. Deixa o PHP escrever nas pastas `fotos/` e `privado/`:

   ```sh
   sudo chgrp -R www-data fotos privado
   sudo chmod 2775 fotos privado
   ```

3. Define a senha do painel. Corre no terminal, dentro da pasta do haze:

   ```sh
   php privado/definir-senha.php
   ```

4. Configura o servidor web com `servidor/nginx.conf` (troca o domínio e a pasta) e ativa o HTTPS com o certbot.
5. Abre `https://o-teu-dominio/painel/`, entra com a senha e, no separador **Perfil**, põe o teu nome, foto e links.

Para pré-visualizar uma partilha (WhatsApp, Instagram…), muda as etiquetas `og:` no topo do `index.html`.

## Ficheiros

| Pasta / ficheiro | O que é |
|---|---|
| `index.html`, `perfil.css`, `perfil.js` | A página pública do perfil |
| `painel/` | O painel com senha |
| `privado/nucleo.php` | Sessão, senha, gravação das fotos e do perfil |
| `privado/definir-senha.php` | Define a senha (só pelo terminal) |
| `fotos/` | As fotos, `lista.json` (ordem e legendas) e `perfil.json` (fica fora do git) |
| `servidor/nginx.conf` | Exemplo de configuração do nginx |

## Licença

[MIT](LICENSE): podes usar, alterar e partilhar, mantendo o aviso de autoria.

Feito por [Afonso Ribeiro](https://afonsoribeiro.com).
