<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    tab: { type: String, default: 'api_traffic' },
    tables: { type: Object, default: () => ({}) },
    rows: { type: Array, default: () => [] },
});

const tabs = [
    { id: 'api_traffic', label: 'API Traffic', icon: '📡' },
    { id: 'provider_logs', label: 'Provider Logs', icon: '🔌' },
    { id: 'provider_events', label: 'Provider Events', icon: '⚡' },
    { id: 'app_events', label: 'App Events', icon: '📋' },
    { id: 'health_checks', label: 'Health Checks', icon: '💓' },
    { id: 'audit', label: 'Audit Logs', icon: '🔍' },
    { id: 'cache', label: 'Cache Store', icon: '💾' },
];

const switchTab = (tabId) => {
    router.get(route('admin.debug-logs.index'), { tab: tabId }, { preserveState: true, replace: true });
};

const expandedRow = ref(null);
const toggle = (idx) => {
    expandedRow.value = expandedRow.value === idx ? null : idx;
};

const columns = (row) => {
    if (!row) return [];
    return Object.keys(row);
};

const isJson = (val) => {
    if (typeof val !== 'string') return false;
    return (val.startsWith('{') || val.startsWith('[')) && val.length > 2;
};

const statusClass = (code) => {
    if (!code) return '';
    const n = Number(code);
    if (n >= 500) return 'text-rose-600 font-bold';
    if (n >= 400) return 'text-amber-600 font-semibold';
    if (n >= 200 && n < 300) return 'text-emerald-600';
    return '';
};
</script>

<template>
    <AdminLayout
        title="🔧 Debug Logs (Temporary)"
        description="All system logs in one place. Remove this page after review."
    >
        <Head title="Debug Logs" />

        <section class="space-y-6">
            <!-- Warning banner -->
            <div class="rounded-2xl border-2 border-dashed border-amber-300 bg-amber-50 px-5 py-3 text-sm text-amber-800">
                ⚠️ <strong>Temporary page</strong> — for development review only. Remove before production deploy.
            </div>

            <!-- Table stats -->
            <div class="grid gap-3 sm:grid-cols-4 lg:grid-cols-7">
                <button
                    v-for="t in tabs"
                    :key="t.id"
                    class="rounded-2xl border px-4 py-3 text-left text-sm transition-all"
                    :class="tab === t.id
                        ? 'border-slate-900 bg-slate-900 text-white shadow-lg'
                        : tables[t.id]?.exists
                            ? 'border-slate-200 bg-white text-slate-700 hover:border-slate-400 hover:shadow'
                            : 'border-slate-100 bg-slate-50 text-slate-400 cursor-not-allowed'"
                    :disabled="!tables[t.id]?.exists"
                    @click="tables[t.id]?.exists && switchTab(t.id)"
                >
                    <div class="text-lg">{{ t.icon }}</div>
                    <div class="mt-1 font-medium">{{ t.label }}</div>
                    <div class="mt-0.5 text-xs" :class="tab === t.id ? 'text-slate-300' : 'text-slate-500'">
                        {{ tables[t.id]?.exists ? `${tables[t.id].count} rows` : 'Table missing' }}
                    </div>
                </button>
            </div>

            <!-- Data table -->
            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table v-if="rows.length" class="min-w-full divide-y divide-slate-200 text-xs font-mono">
                        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-3 py-2 text-left">#</th>
                                <th
                                    v-for="col in columns(rows[0]).slice(0, 10)"
                                    :key="col"
                                    class="px-3 py-2 text-left"
                                >{{ col }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template v-for="(row, idx) in rows" :key="idx">
                                <tr
                                    class="cursor-pointer hover:bg-slate-50/80 transition-colors"
                                    @click="toggle(idx)"
                                >
                                    <td class="px-3 py-2 text-slate-400">{{ idx + 1 }}</td>
                                    <td
                                        v-for="col in columns(row).slice(0, 10)"
                                        :key="col"
                                        class="px-3 py-2 max-w-[200px] truncate"
                                        :class="col === 'status_code' || col === 'http_status' ? statusClass(row[col]) : ''"
                                    >
                                        <template v-if="row[col] === null || row[col] === ''">
                                            <span class="text-slate-300">—</span>
                                        </template>
                                        <template v-else-if="typeof row[col] === 'boolean'">
                                            <span :class="row[col] ? 'text-emerald-600' : 'text-rose-500'">
                                                {{ row[col] ? '✓' : '✗' }}
                                            </span>
                                        </template>
                                        <template v-else>
                                            {{ String(row[col]).substring(0, 80) }}{{ String(row[col]).length > 80 ? '…' : '' }}
                                        </template>
                                    </td>
                                </tr>
                                <!-- Expanded detail -->
                                <tr v-if="expandedRow === idx">
                                    <td :colspan="Math.min(columns(row).length, 10) + 1" class="bg-slate-50 p-0">
                                        <div class="max-h-[500px] overflow-auto p-4 space-y-3">
                                            <div v-for="col in columns(row)" :key="col" class="flex gap-3">
                                                <div class="w-40 flex-shrink-0 text-[11px] font-semibold text-slate-500 uppercase">{{ col }}</div>
                                                <div class="flex-1 min-w-0">
                                                    <pre
                                                        v-if="isJson(String(row[col] ?? ''))"
                                                        class="whitespace-pre-wrap break-all rounded-xl bg-white border border-slate-200 p-3 text-xs text-slate-800 max-h-60 overflow-auto"
                                                    >{{ row[col] }}</pre>
                                                    <span v-else-if="row[col] === null" class="text-slate-300 italic">null</span>
                                                    <span v-else class="text-slate-800 break-all">{{ row[col] }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>

                    <div v-else class="px-6 py-12 text-center text-sm text-slate-400">
                        No rows found in this table.
                    </div>
                </div>

                <div v-if="rows.length" class="border-t border-slate-200 bg-slate-50 px-4 py-2 text-xs text-slate-500">
                    Showing latest {{ rows.length }} rows (max 50)
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
