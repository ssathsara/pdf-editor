import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from './locales/en.json';

export const SUPPORTED_LOCALES = [
    { code: 'en', label: 'English' },
    { code: 'si', label: 'සිංහල' },
    { code: 'ta', label: 'தமிழ்' },
    { code: 'es', label: 'Español' },
    { code: 'fr', label: 'Français' },
    { code: 'de', label: 'Deutsch' },
] as const;

export type LocaleCode = (typeof SUPPORTED_LOCALES)[number]['code'];

// Non-English bundles are code-split and loaded on demand; missing keys fall back to English.
const loaders: Record<Exclude<LocaleCode, 'en'>, () => Promise<{ default: Record<string, unknown> }>> = {
    si: () => import('./locales/si.json'),
    ta: () => import('./locales/ta.json'),
    es: () => import('./locales/es.json'),
    fr: () => import('./locales/fr.json'),
    de: () => import('./locales/de.json'),
};

void i18n.use(initReactI18next).init({
    resources: { en: { translation: en } },
    lng: 'en',
    fallbackLng: 'en',
    interpolation: { escapeValue: false }, // React escapes
    returnNull: false,
});

export async function setLocale(code: string): Promise<void> {
    const locale = (SUPPORTED_LOCALES.find((l) => l.code === code)?.code ?? 'en') as LocaleCode;
    if (locale !== 'en' && !i18n.hasResourceBundle(locale, 'translation')) {
        const bundle = await loaders[locale]();
        i18n.addResourceBundle(locale, 'translation', bundle.default, true, true);
    }
    await i18n.changeLanguage(locale);
    document.documentElement.lang = locale;
}

export default i18n;
