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
- **Guias do RS (`src/content/guias/` — 18 guias):** utilidade pública, impostos (IPVA RS, NFG, IPTU Porto Alegre e Caxias do Sul), mobilidade (Free Flow, Trensurb), trânsito (Detran-RS/CNH, CIN/IGP-RS), economia (Menor Preço Nota Gaúcha, Cesta Básica POA), defesa civil, turismo (Gramado/Canela, Vale dos Vinhedos, Cambará do Sul/Cânions, Litoral Norte) e cultura (Expointer, Feira do Livro, Feriados/20 de Setembro).
- **Notícias e Análises (`src/content/noticias/` — 5 matérias):** rotas individuais em `src/pages/noticias/[slug].astro` com tempo de leitura, breadcrumb, notícias relacionadas e schema `NewsArticle`.
- **Páginas de Serviço e Agenda:**
  - `src/pages/eventos.astro` + `src/data/eventos.json` (calendário Dez/2026–Mar/2027 com `ItemList`/`Event` JSON-LD).
  - `src/pages/ofertas.astro`, `src/pages/precos.astro` e `src/pages/grenal.astro`.
- **Mídia Otimizada:** 14 capas editoriais WebP `1200×675` em `public/images/` (2 notícias + 12 guias; 9 capas restantes pendentes de geração por cota da ferramenta).

### 2. Jogos em Tempo Real (API-Football + Cache SQLite)
- **Endpoint Proxy (`public/api/jogos.php`):** integra com `v3.football.api-sports.io` usando a chave armazenada fora de `public_html` (`data/secrets.php`).
- **Cache Adaptativo e Proteção de Cota:** tabelas `sports_cache` (TTL de 2 min ao vivo, 5 min até 2h antes da partida, 30 min fora de horário) e `sports_quota` (teto diário configurável, padrão `90 req/dia`), além de filtro de janela ±7 dias.
- **Filtro Regional:** separa automaticamente **Clubes do RS** (Gauchão e partidas de Grêmio, Inter, Juventude, Caxias, Ypiranga, São José, Brasil de Pelotas etc.) e **Destaques do Brasil**.
- **Interface Dinâmica (`src/pages/jogos.astro` e `src/pages/index.astro`):** filtros de data (`Ontem`, `Hoje`, `Amanhã`), alternância de escopo, atualização manual e auto-refresh a cada 60s com partida ao vivo na aba visível.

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
