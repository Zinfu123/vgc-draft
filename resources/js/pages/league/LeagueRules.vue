<script setup lang="ts">
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

type LayoutProps = InstanceType<typeof LeagueDetailLayout>['$props'];

interface RuleItem {
    label: string;
    value: string;
}

interface RuleSection {
    key: string;
    title: string;
    auto: boolean;
    items: RuleItem[];
    notes: { id: number; body_html: string }[];
    body_html: string | null;
    id: number | null;
}

interface RulesVersion {
    version: number;
    changes: string[];
    note: string | null;
    published_at: string | null;
}

const props = defineProps<{
    league: LayoutProps['league'];
    teams: LayoutProps['teams'];
    draft: LayoutProps['draft'];
    adminFlag: LayoutProps['adminFlag'];
    matchConfig: LayoutProps['matchConfig'];
    glance: RuleItem[];
    ruleSections: RuleSection[];
    history: RulesVersion[];
    rulesVersion: number | null;
    rulesUpdatedAt: string | null;
    openSpots: number;
}>();

/** LeagueStatus.Registration */
const isRegistration = computed(() => props.league.status === 2);
const isAdmin = computed(() => props.adminFlag === true || props.adminFlag === 1);

function formatDate(value: string | null): string | null {
    if (!value) return null;
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? null : date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
}

const updatedLabel = computed(() => formatDate(props.rulesUpdatedAt));
</script>

<template>
    <LeagueDetailLayout :league="league" section="rules" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Rules · ${league.name}`" />

        <div class="flex flex-col gap-6 pt-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold">League rules</h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        <template v-if="isRegistration">
                            Registration is open<span v-if="openSpots > 0"> with {{ openSpots }} {{ openSpots === 1 ? 'spot' : 'spots' }} left</span>.
                        </template>
                        <template v-if="updatedLabel"> Last updated {{ updatedLabel }} (version {{ rulesVersion }}).</template>
                        Settings below come straight from the league and stay current.
                    </p>
                </div>
                <a
                    v-if="isAdmin"
                    :href="route('leagues.admin.rules', { league: league.id })"
                    class="inline-flex h-9 items-center rounded-md border border-input px-3 text-sm font-medium hover:bg-accent"
                >
                    Edit rules
                </a>
            </div>

            <section aria-labelledby="glance-heading" class="flex flex-col gap-3">
                <h3 id="glance-heading" class="text-sm font-semibold tracking-wide text-muted-foreground uppercase">At a glance</h3>
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <div v-for="tile in glance" :key="tile.label" class="rounded-lg border border-border bg-card p-3">
                        <dt class="text-xs font-medium text-muted-foreground">{{ tile.label }}</dt>
                        <dd class="mt-1 text-sm font-semibold">{{ tile.value }}</dd>
                    </div>
                </dl>
            </section>

            <div class="grid items-start gap-4 md:grid-cols-2">
                <section
                    v-for="ruleSection in ruleSections"
                    :key="ruleSection.key"
                    class="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                >
                    <h3 class="text-base font-semibold">{{ ruleSection.title }}</h3>
                    <dl v-if="ruleSection.items.length" class="flex flex-col gap-2 text-sm">
                        <div v-for="item in ruleSection.items" :key="item.label" class="grid gap-0.5 sm:grid-cols-[9rem_minmax(0,1fr)] sm:gap-3">
                            <dt class="text-muted-foreground">{{ item.label }}</dt>
                            <dd>{{ item.value }}</dd>
                        </div>
                    </dl>
                    <!-- Markdown is rendered server-side with raw HTML escaped. -->
                    <div v-if="ruleSection.body_html" class="rules-prose text-sm" v-html="ruleSection.body_html" />
                    <div
                        v-for="note in ruleSection.notes"
                        :key="note.id"
                        class="rules-prose border-t border-dashed border-border pt-3 text-sm"
                        v-html="note.body_html"
                    />
                </section>

                <section v-if="history.length" class="flex flex-col gap-3 rounded-xl border border-border bg-muted/40 p-5">
                    <h3 class="text-base font-semibold">Recent rule changes</h3>
                    <ol class="flex flex-col gap-3 text-sm">
                        <li v-for="entry in history" :key="entry.version">
                            <p class="font-medium">Version {{ entry.version }} · {{ formatDate(entry.published_at) }}</p>
                            <p v-if="entry.note" class="text-muted-foreground">{{ entry.note }}</p>
                            <ul class="mt-1 list-disc pl-5 text-muted-foreground">
                                <li v-for="change in entry.changes" :key="change">{{ change }}</li>
                            </ul>
                        </li>
                    </ol>
                </section>
            </div>
        </div>
    </LeagueDetailLayout>
</template>

<style scoped>
.rules-prose :deep(p) {
    margin: 0 0 0.5rem;
    line-height: 1.55;
}
.rules-prose :deep(p:last-child) {
    margin-bottom: 0;
}
.rules-prose :deep(ul),
.rules-prose :deep(ol) {
    margin: 0 0 0.5rem;
    padding-left: 1.25rem;
}
.rules-prose :deep(ul) {
    list-style: disc;
}
.rules-prose :deep(ol) {
    list-style: decimal;
}
.rules-prose :deep(a) {
    text-decoration: underline;
    text-underline-offset: 2px;
}
.rules-prose :deep(strong) {
    font-weight: 600;
}
</style>
