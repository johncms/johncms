/**
 * The translation of CKEditor for a language of the site.
 *
 * CKEditor names some translations otherwise: its "zh" is traditional Chinese and "zh-cn" the
 * simplified, and the Portuguese and Serbian of the site are its "pt-br" and "sr-latn". Any other
 * language is looked up by its own name, then by the language without the region.
 */
const NAMES: Record<string, string> = {
  'pt': 'pt-br',
  'sr': 'sr-latn',
  'zh-hans': 'zh-cn',
  'zh-hant': 'zh',
};

/** The names to look for, the most specific first. `locale` is lower case, with hyphens. */
export function translationNames(locale: string): string[] {
  const named = NAMES[locale];

  return named ? [named] : [locale, locale.split('-')[0]];
}
