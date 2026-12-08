# ViuRS — O Rio Grande em um só lugar

Portal regional do Rio Grande do Sul construído com **Astro 7** (saída estática) + **PHP 8.3** + **SQLite (WAL)** hospedado na Hostinger (`https://viurs.com.br`).

---

## Stack e Arquitetura

- **Frontend / SSG:** Astro `^7.2.9`, `@astrojs/sitemap`, CSS design system próprio (`src/styles/global.css`), Content Layer com validação Zod (`src/content.config.ts`).
- **Hospedagem e Roteamento:** Hostinger LiteSpeed/hcdn com `public/.htaccess` (`DirectorySlash Off`, HTTPS forçado, domínio apex sem `www`, URLs limpas sem `.html`, `ErrorDocument 404 /404.html`, cabeçalhos de segurança e cache longo para assets/`/_astro/*`).
- **Backend Leve e Persistência:** PHP `8.3` (`public/api/*.php`) conectado a SQLite em modo WAL fora da raiz web (`~/domains/viurs.com.br/data/viurs.sqlite`), definido por `database/schema.sql`.
- **Segredos e Configuração:** variáveis públicas e de deploy documentadas em `.env.example` e credenciais externas em `database/secrets.example.php` (nunca versionar `.env` nem `secrets.php`).

---

## Features Implementadas

### 1. Conteúdo Editorial, Guias Evergreen e Imagens
- **Guias do RS (`src/content/guias/` — 23 guias):** utilidade pública (Defesa Civil, Concursos Públicos RS), impostos (IPVA RS, NFG, IPTU Porto Alegre, Canoas, Caxias do Sul e Pelotas), mobilidade (Free Flow, Trensurb, Aeroporto Salgado Filho e Rodoviária de Porto Alegre), trânsito (Detran-RS/CNH, CIN/IGP-RS), economia (Menor Preço Nota Gaúcha, Cesta Básica POA), turismo (Gramado/Canela, Vale dos Vinhedos, Cambará do Sul/Cânions, Litoral Norte) e cultura (Expointer, Feira do Livro, Feriados/20 de Setembro).
- **Notícias e Análises (`src/content/noticias/` — 5 matérias):** rotas individuais em `src/pages/noticias/[slug].astro` com tempo de leitura, breadcrumb, notícias relacionadas e schema `NewsArticle`.
- **Páginas de Serviço e Agenda:**
  - `src/pages/eventos.astro` + `src/data/eventos.json` (calendário Dez/2026–Mar/2027 com `ItemList`/`Event` JSON-LD).
  - `src/pages/ofertas.astro`, `src/pages/precos.astro` e `src/pages/grenal.astro`.
- **Mídia Otimizada:** 27 capas editoriais WebP `1200×675` em `public/images/` (5 notícias + 22 guias com capa).

### 2. Jogos e Classificação em Tempo Real (API-Football + Cache SQLite)
- **Jogos do Dia (`public/api/jogos.php` + `src/pages/jogos.astro`):** integra com `v3.football.api-sports.io` usando a chave armazenada fora de `public_html` (`data/secrets.php`), com cache adaptativo (2 min ao vivo, 5 min até 2h antes, 30 min padrão) e janela ±7 dias.
- **Classificação (`public/api/classificacao.php` + `src/pages/classificacao.astro`):** tabelas oficiais do **Brasileirão Série A (`league=71`)** e **Campeonato Gaúcho (`league=477`)** com seleção transparente das temporadas **2022–2024** disponíveis no plano gratuito da API-Football, cache SQLite (24h para temporadas encerradas / 6h para correntes), destaque para clubes do RS, zonas de classificação/rebaixamento e histórico recente (`Últ. 5`).
- **Proteção de Cota e Filtro Regional:** tabelas `sports_cache` e `sports_quota` (teto diário configurável, padrão `90 req/dia`), separando automaticamente **Clubes do RS** (Gauchão e partidas/posições de Grêmio, Inter, Juventude, Caxias, Ypiranga, São José, Brasil de Pelotas etc.) e **Destaques do Brasil**.
- **Interface Dinâmica (`src/pages/jogos.astro`, `src/pages/classificacao.astro` e `src/pages/index.astro`):** filtros de data (`Ontem`, `Hoje`, `Amanhã`), alternância de campeonato/escopo, atualização manual controlada e auto-refresh a cada 60s com partida ao vivo na aba visível.

### 3. Captura de Leads (Newsletter) e Formulário de Contato
- **Newsletter (`src/components/NewsletterBox.astro` + `public/api/newsletter.php`):** integrado na Home, Guias e Notícias; grava em `newsletter_subscribers` com consentimento LGPD datado, cidade opcional no RS, origem, `unsubscribe_token`, honeypot anti-spam e rate limit por hash SHA-256 do IP.
- **Contato (`src/pages/contato.astro` + `public/api/contato.php`):** grava em `contact_messages` antes de disparar `mail()`, com proteção contra *header injection*, honeypot e rate limit.
- **Bloqueio Web:** `public/.htaccess` retorna `403 Forbidden` para acesso direto a `api/db.php` e extensões `.sqlite`/`.db`/`.sql`.

### 4. SEO Técnico, Compliance LGPD e Google AdSense
- **SEO:** `@astrojs/sitemap` (`sitemap-index.xml` excluindo `/404`), `public/robots.txt`, URLs `canonical` e `og:url` limpas sem `.html`, `og:image` absoluto, e dados estruturados JSON-LD (`Organization`, `WebSite`, `NewsArticle`, `Article`, `FAQPage`, `Event`, `BreadcrumbList`).
- **Google AdSense & Consent Mode v2:**
  - `src/layouts/BaseLayout.astro` carrega condicionalmente `adsbygoogle.js`, `<meta name="google-adsense-account">` e GA4 (respeitando `hideAds` na página `404.astro`).
  - `src/components/AdSlot.astro` com reserva de altura anti-CLS (modo AdSense real, placeholder para mídia direta `/anuncie` ou oculto pré-aprovação).
  - `src/components/CookieBanner.astro` integrado ao Google Consent Mode v2 (`default denied` até escolha do usuário).
  - Páginas institucionais e legais completas: `/sobre`, `/contato`, `/anuncie`, `/politica-de-privacidade`, `/termos-de-uso` e `/404`.

---

## Comandos Principais

```powershell
# Desenvolvimento local
npm install
npm run dev

# Build estático (./dist)
npm run build

# Deploy automatizado via SSH/SCP para Hostinger (gera dist/ads.txt se PUBLIC_ADSENSE_CLIENT válido)
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\deploy-hostinger.ps1

# Consultar métricas do SQLite remoto (newsletter e mensagens de contato)
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\db-stats.ps1

# Configurar ou rotacionar a chave da API-Football na Hostinger (fora de public_html)
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\set-football-key.ps1
```

## Variáveis de Ambiente

Copie `.env.example` para `.env` (nunca versionar `.env`):

- `PUBLIC_SITE_URL`, `PUBLIC_CONTACT_EMAIL`
- `PUBLIC_ADSENSE_CLIENT`, `PUBLIC_ADSENSE_SLOT_TOP`, `PUBLIC_ADSENSE_SLOT_INLINE`, `PUBLIC_ADSENSE_SLOT_ARTICLE`
- `PUBLIC_GA4_ID`, `PUBLIC_GSC_VERIFICATION`, `PUBLIC_SHOW_AD_PLACEHOLDERS`
- `HOSTINGER_SSH_HOST`, `HOSTINGER_SSH_PORT`, `HOSTINGER_SSH_USER`, `HOSTINGER_REMOTE_DIR`
