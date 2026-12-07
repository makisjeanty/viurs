# Migrar o ViuRS do Netlify para a Hostinger

Guia com o **porquê** de cada passo. O ViuRS é um site estático (Astro): depois do
build vira uma pasta de HTML, CSS, JS e imagens. Hospedar é colocar essa pasta no
servidor. Não precisa de Node nem de banco de dados.

> **Antes de tudo:** este repositório (`main`) ainda **não tem o portal**. Ele só tem as
> páginas de contato, obrigado, privacidade e sobre. O portal (início, notícias, jogos,
> Gre-Nal, eventos, ofertas, preços) é o projeto Astro de 29/08 que está no Netlify.
> Não publique só esta pasta como site: ficaria sem página inicial.

## O que mudou nesta branch e por quê

| Arquivo | O que é | Por quê |
|---|---|---|
| `public/contato/enviar.php` | Recebe o formulário e manda e-mail | O `data-netlify` só funciona no Netlify. Na Hostinger quem recebe o formulário é um script PHP. |
| `public/contato/index.html` | Formulário agora aponta para `enviar.php` | Sem isso o botão Enviar daria erro 404. |
| `public/.htaccess` | Regras do Apache: HTTPS, cache, bloqueio de arquivos ocultos | O Netlify fazia isso pelo `netlify.toml`. Na Hostinger é pelo `.htaccess`. |

O `netlify.toml` foi mantido só como referência. A Hostinger não lê esse arquivo.

## Passo a passo

### 1. Montar o site completo (feito uma vez, no seu computador)
1. Baixe o projeto Astro (Netlify > Deploys > deploy de 29/08 > Options > Download source code).
2. Copie para dentro da pasta `public/` do projeto Astro: `contato/`, `obrigado/`,
   `privacidade/`, `sobre/`, `cookie-banner.html` e `.htaccess`.
   *Por quê:* o Astro copia tudo que está em `public/` para a pasta final sem alterar.
3. Rode `npm install` e `npm run build`. Sai a pasta `dist/`, que é o site pronto.
4. Ligue os links "Contato", "Quem somos" e "Política de Privacidade" do rodapé,
   que hoje apontam para `#`, para `/contato/`, `/sobre/` e `/privacidade/`.
5. Cole o ID real do Google Tag Manager em `cookie-banner.html` (hoje é `GTM-XXXXXXX`,
   então a análise de acesso não funciona).

### 2. Preparar a Hostinger (hPanel)
1. **E-mail:** crie `contato@viurs.com.br` em Emails > Contas de e-mail.
   *Por quê:* é o destino do formulário.
2. **Domínio:** adicione `viurs.com.br` ao plano (Sites > Adicionar site > hospedagem vazia).
3. **Não ative ainda** o redirecionamento para HTTPS. O SSL só existe depois do DNS apontar.

### 3. Subir os arquivos
1. No hPanel, abra **Gerenciador de arquivos** > `public_html`.
2. Envie **o conteúdo** da pasta `dist/` (não a pasta em si). O `index.html` precisa ficar direto
   em `public_html/index.html`.
3. Confira que `.htaccess` subiu (arquivos com ponto ficam ocultos: ative "mostrar ocultos").

### 4. Testar antes de trocar o DNS
- Abra o site pelo endereço temporário que a Hostinger mostra, ou edite o arquivo `hosts` do seu computador.
- Teste: página inicial, cada seção, `/contato/`, `/sobre/`, `/privacidade/`.
- Envie o formulário de contato e confira se o e-mail chegou em `contato@viurs.com.br`.
  *Por quê:* e-mail por PHP é a parte que mais falha. Veja também a pasta de spam.

### 5. Trocar o DNS (o momento da virada)
1. Anote os registros atuais do `viurs.com.br` (onde o DNS está hoje, provavelmente Registro.br
   ou Netlify DNS). *Por quê:* é o seu plano de volta.
2. Aponte o domínio para os servidores/IP da Hostinger, como o hPanel indicar.
3. A propagação leva de minutos a algumas horas. O site antigo no Netlify continua no ar até lá.
4. Quando o domínio abrir na Hostinger, ative o SSL (Segurança > SSL) e só então confirme
   que o redirecionamento HTTPS do `.htaccess` funciona.

### 6. Depois da virada
- Mantenha o Netlify por alguns dias como plano de volta; depois pause ou apague o projeto.
- Acesse `https://viurs.com.br/` e `http://viurs.com.br/` e confira se o segundo vai para HTTPS.

## Limites que você deve conhecer
- **E-mail por `mail()`** é simples, mas sem garantia de entrega. Se começar a cair em spam,
  o próximo passo é usar SMTP autenticado ou um serviço como o Resend.
- **Sem anti-spam além do honeypot.** Se aparecerem muitos robôs, adicione um captcha.
- **Sem deploy automático.** No Netlify um `git push` publicava sozinho. Na Hostinger você
  envia os arquivos de novo (ou configura Git/FTP automatizado depois).
