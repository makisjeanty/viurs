import { defineCollection, z } from 'astro:content';
import { glob } from 'astro/loaders';

const noticias = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/noticias' }),
  schema: z.object({
    title: z.string(),
    date: z.string(),
    summary: z.string(),
    category: z.enum(['Política', 'Economia', 'Clima', 'Enchentes', 'Comunidade', 'Tecnologia']),
    image: z.string().optional(),
    author: z.string(),
  }),
});

const guias = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/guias' }),
  schema: z.object({
    title: z.string(),
    description: z.string(),
    category: z.enum([
      'Utilidade Pública',
      'Economia & Impostos',
      'Turismo no RS',
      'Mobilidade',
      'Esporte & Cultura',
    ]),
    updatedAt: z.string(),
    author: z.string().default('Redação ViuRS'),
    featured: z.boolean().default(false),
    image: z.string().optional(),
    officialSources: z
      .array(
        z.object({
          label: z.string(),
          url: z.string().url(),
        })
      )
      .optional(),
    faq: z
      .array(
        z.object({
          question: z.string(),
          answer: z.string(),
        })
      )
      .optional(),
  }),
});

export const collections = { noticias, guias };
