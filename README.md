# ViuRS

Portal de notícias e serviços locais do Rio Grande do Sul.

## Situação da hospedagem

- **Hoje:** o portal (Astro) está no ar no Netlify, projeto `makissolutions`, em `viurs.com.br`.
- **Este repositório:** contém só as páginas institucionais (contato, obrigado, privacidade,
  sobre) e o banner de cookies, em `public/`. O código do portal ainda não foi versionado aqui.
- **Migração para a Hostinger:** veja [DEPLOY-HOSTINGER.md](DEPLOY-HOSTINGER.md).

## Estrutura

```
public/
  .htaccess            regras do Apache (Hostinger)
  contato/             formulário + enviar.php (envio por e-mail)
  obrigado/            confirmação do envio
  privacidade/ sobre/  páginas institucionais
  cookie-banner.html   banner de consentimento + Google Tag Manager
```
