/**
 * Admin sidebar navigation.
 *
 * Clear daily flow:
 * 1) Work  2) People  3) Money  4) Providers  5) Content  6) Marketing  7) App  8) Admin tools
 */
export const navigationItems = [
    {
        label: 'Dashboard',
        route: 'admin.dashboard',
        startsWith: '/admin/dashboard',
        icon: 'dashboard',
    },
    {
        label: 'Operations',
        icon: 'orders',
        children: [
            {
                label: 'Orders',
                route: 'admin.orders.index',
                startsWith: '/admin/orders',
                inactiveWhenStartsWith: '/admin/orders/book',
                permission: 'orders.view',
                icon: 'orders',
            },
            {
                label: 'Book for customer',
                route: 'admin.orders.book',
                startsWith: '/admin/orders/book',
                permission: 'orders.agent-book',
                icon: 'orders',
            },
            {
                label: 'Support',
                route: 'admin.support.index',
                startsWith: '/admin/support',
                permission: 'support.view',
                icon: 'support',
            },
        ],
    },
    {
        label: 'People',
        icon: 'users',
        children: [
            {
                label: 'Customers',
                route: 'admin.customers.index',
                startsWith: '/admin/customers',
                permission: 'users.view',
                icon: 'users',
            },
            {
                label: 'Team',
                route: 'admin.team.index',
                startsWith: '/admin/team',
                permission: 'users.view',
                icon: 'team',
            },
        ],
    },
    {
        label: 'Finance',
        icon: 'finance',
        children: [
            {
                label: 'Finance overview',
                route: 'admin.finance.index',
                startsWith: '/admin/finance',
                permission: 'finance.view',
                icon: 'finance',
            },
            {
                label: 'Customer Wallets',
                route: 'admin.customer-wallets.index',
                startsWith: '/admin/customer-wallets',
                permission: 'customer-wallets.view',
                icon: 'finance',
            },
            {
                label: 'Approvals',
                route: 'admin.approvals.index',
                startsWith: '/admin/approvals',
                permission: 'approvals.view',
                icon: 'governance',
            },
            {
                label: 'Exchange Rates',
                route: 'admin.exchange-rates.index',
                startsWith: '/admin/exchange-rates',
                permission: 'exchange-rates.view',
                icon: 'settings',
                matchExact: true,
            },
            {
                label: 'FX daily report',
                route: 'admin.exchange-rates.daily-report',
                startsWith: '/admin/exchange-rates/daily-report',
                permission: 'exchange-rates.view',
                icon: 'finance',
            },
        ],
    },
    {
        label: 'Providers',
        icon: 'suppliers',
        children: [
            {
                label: 'Providers',
                route: 'admin.suppliers.index',
                startsWith: '/admin/suppliers',
                permission: 'suppliers.view',
                icon: 'suppliers',
            },
            {
                label: 'Provider ledger',
                route: 'admin.provider-wallets.index',
                startsWith: '/admin/provider-wallets',
                permission: 'provider-wallets.view',
                icon: 'finance',
            },
            {
                label: 'Settlements',
                route: 'admin.settlements.index',
                startsWith: '/admin/settlements',
                permission: 'settlements.view',
                icon: 'finance',
            },
            {
                label: 'Provider Health',
                route: 'admin.provider-health.index',
                startsWith: '/admin/provider-health',
                permission: 'provider-health.view',
                icon: 'health',
            },
            {
                label: 'Partners',
                route: 'admin.partners.index',
                startsWith: '/admin/partners',
                permission: 'partners.view',
                icon: 'governance',
            },
        ],
    },
    {
        label: 'Content',
        icon: 'content',
        children: [
            {
                label: 'Airports',
                route: 'admin.airports.index',
                startsWith: '/admin/airports',
                permission: 'settings.manage',
                icon: 'airports',
            },
            {
                label: 'Flight Calendar',
                route: 'admin.flight-calendar.index',
                startsWith: '/admin/flight-calendar',
                permission: 'settings.manage',
                icon: 'airports',
            },
            {
                label: 'Products',
                route: 'admin.home.index',
                startsWith: '/admin/home',
                permission: 'settings.manage',
                icon: 'content',
            },
            {
                label: 'Options & Market',
                route: 'admin.catalog.index',
                startsWith: '/admin/catalog',
                permission: 'settings.manage',
                icon: 'content',
            },
            {
                label: 'Policies & Terms',
                route: 'admin.content.index',
                startsWith: '/admin/content',
                permission: 'settings.manage',
                icon: 'governance',
            },
        ],
    },
    {
        label: 'Marketing',
        icon: 'notifications',
        children: [
            {
                label: 'Loyalty',
                route: 'admin.loyalty.index',
                startsWith: '/admin/loyalty',
                permission: 'loyalty.view',
                icon: 'loyalty',
            },
            {
                label: 'Promo card',
                route: 'admin.promo.index',
                startsWith: '/admin/promo',
                permission: 'loyalty.view',
                icon: 'content',
            },
            {
                label: 'Notifications',
                route: 'admin.notifications.index',
                startsWith: '/admin/notifications',
                permission: 'notifications.view',
                icon: 'notifications',
            },
        ],
    },
    {
        label: 'Platform',
        icon: 'governance',
        children: [
            {
                label: 'Mobile App',
                route: 'admin.mobile-app.index',
                startsWith: '/admin/mobile-app',
                permission: 'settings.manage',
                icon: 'governance',
            },
            {
                label: 'AI Assistant',
                route: 'admin.ai.settings.index',
                startsWith: '/admin/ai',
                inactiveWhenStartsWith: '/admin/ai/logs',
                permission: 'settings.manage',
                icon: 'governance',
            },
            {
                label: 'AI request logs',
                route: 'admin.ai.logs.index',
                startsWith: '/admin/ai/logs',
                permission: 'settings.manage',
                icon: 'monitoring',
            },
        ],
    },
    {
        label: 'System',
        icon: 'settings',
        children: [
            {
                label: 'System health',
                route: 'admin.monitoring.index',
                startsWith: '/admin/monitoring',
                permission: 'monitoring.view',
                icon: 'monitoring',
            },
            {
                label: 'Governance',
                route: 'admin.governance.dashboard',
                startsWith: '/admin/governance',
                permission: 'governance.view',
                icon: 'governance',
            },
            {
                label: 'Audit Center',
                route: 'admin.audit.index',
                startsWith: '/admin/audit',
                permission: 'audit.view',
                icon: 'governance',
            },
            {
                label: 'API Traffic',
                route: 'admin.api-traffic.index',
                startsWith: '/admin/api-traffic',
                permission: 'audit.view',
                icon: 'monitoring',
            },
            {
                label: 'Provider API Logs',
                route: 'admin.provider-api-logs.index',
                startsWith: '/admin/provider-api-logs',
                permission: 'audit.view',
                icon: 'monitoring',
            },
            {
                label: 'Settings',
                route: 'admin.settings.index',
                startsWith: '/admin/settings',
                permission: 'settings.manage',
                icon: 'settings',
            },
        ],
    },
];
