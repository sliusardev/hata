import { defineConfig } from 'astro/config';
import starlight from '@astrojs/starlight';

export default defineConfig({
    site: 'https://sliusardev.github.io',
    base: '/hata',
    integrations: [
        starlight({
            title: 'Hata',
            description: 'A content management framework for Laravel: admin panel, content types, themes, blocks and menus.',
            social: [{ icon: 'github', label: 'GitHub', href: 'https://github.com/sliusardev/hata' }],
            sidebar: [
                {
                    label: 'Start here',
                    items: [
                        { label: 'What Hata is', slug: 'start/introduction' },
                        { label: 'Installing and updating', slug: 'start/installation' },
                    ],
                },
                {
                    label: 'Your own data',
                    items: [
                        { label: 'Resources and pages', slug: 'data/resources-and-pages' },
                        { label: 'Forms and fields', slug: 'data/forms' },
                        { label: 'Contact forms', slug: 'data/public-forms' },
                        { label: 'Message templates', slug: 'data/message-templates' },
                        { label: 'Online payments', slug: 'data/payments' },
                        { label: 'Widgets and dashboards', slug: 'data/widgets' },
                        { label: 'Notifications', slug: 'data/notifications' },
                        { label: 'Features to switch on and off', slug: 'data/features' },
                        { label: 'Exports to Excel', slug: 'data/exports' },
                        { label: 'Redirects', slug: 'data/redirects' },
                        { label: 'Security', slug: 'data/security' },
                        { label: 'Analytics and consent', slug: 'data/analytics' },
                        { label: 'Global fields', slug: 'data/global-fields' },
                        { label: 'Structured data', slug: 'data/structured-data' },
                        { label: 'Packages and plugins', slug: 'data/plugins' },
                    ],
                },
                {
                    label: 'Themes',
                    items: [
                        { label: 'How themes work', slug: 'themes/overview' },
                        { label: 'A theme step by step', slug: 'themes/guide' },
                    ],
                },
                { label: 'Reference', items: [{ autogenerate: { directory: 'reference' } }] },
            ],
        }),
    ],
});
