export const SITE_CONFIG = {
  name: 'ViuRS',
  tagline: 'O Rio Grande em um só lugar',
  description:
    'Portal regional do Rio Grande do Sul — Notícias, jogos, Gre-Nal, eventos, ofertas e comparação de preços.',
  url: (import.meta.env.PUBLIC_SITE_URL || 'https://viurs.com.br').replace(/\/$/, ''),
  facebookUrl: 'https://www.facebook.com/profile.php?id=61597542246487',
  contactEmail: import.meta.env.PUBLIC_CONTACT_EMAIL || 'contato@viurs.com.br',
  adsenseClient: (import.meta.env.PUBLIC_ADSENSE_CLIENT || '').trim(),
  adsenseSlots: {
    top: (import.meta.env.PUBLIC_ADSENSE_SLOT_TOP || '').trim(),
    inline: (import.meta.env.PUBLIC_ADSENSE_SLOT_INLINE || '').trim(),
    article: (import.meta.env.PUBLIC_ADSENSE_SLOT_ARTICLE || '').trim(),
  },
  ga4Id: (import.meta.env.PUBLIC_GA4_ID || '').trim(),
  gscVerification: (import.meta.env.PUBLIC_GSC_VERIFICATION || '').trim(),
  showAdPlaceholders: import.meta.env.PUBLIC_SHOW_AD_PLACEHOLDERS === 'true',
} as const;
