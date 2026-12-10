<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { type AppPageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type LayoutProps = InstanceType<typeof LeagueDetailLayout>['$props'];

interface RuleSection {
    key: string;
    title: string;
    auto: boolean;
    items: { label: string; value: string }[];
}

interface CustomSection {
    id: number;
    title: string | null;
    body: string;
    attached_to: string | null;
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
    ruleSections: RuleSection[];
    customSections: CustomSection[];
    autoSectionTitles: Record<string, string>;
    /** Null until the rules are published for the first time. */
    pendingChanges: string[] | null;
    history: RulesVersion[];
    rulesVersion: number | null;
    hasDiscordWebhook: boolean;
    acknowledgedCount: number;
    teamCount: number;
}>();

const page = usePage<AppPageProps>();
const flashSuccess = computed(() => page.props.flash?.success ?? null);

/** Starting text for common rules leagues write by hand. */
const TEMPLATES: { title: string; body: string }[] = [
    {
        title: 'Terastallization',
        body: "Open Tera sheet: send your opponent your Tera types before the set. Terastallizing into a type that isn't on your sheet forfeits the set. Any Pokémon may Tera into any type.",
    },
    { title: 'Item clause', body: 'No duplicate items on a team, and no duplicate Pokémon.' },
    {
        title: 'Timeouts and disconnects',
        body: 'A timeout or disconnect counts as a loss for that game. If both coaches agree, the game can be replayed instead.',
    },
    {
        title: 'Replacements',
        body: 'If a coach drops, a replacement is chosen from applicants. Trades the previous coach used are not held against them.',
    },
    {
        title: 'Coach expectations',
        body: 'Be active and responsive on Discord, schedule your set early in the week, and respect other coaches. Moderator decisions are final.',
    },
];

const editingId = ref<number | 'new' | null>(null);
const sectionForm = useForm({ title: '', body: '', attached_to: null as string | null });

const standaloneSections = computed(() => props.customSections.filter((s) => s.attached_to === null));
const notesFor = (key: string) => props.customSections.filter((s) => s.attached_to === key);

function startNew(attachedTo: string | null = null, template: { title: string; body: string } | null = null): void {
    sectionForm.clearErrors();
    sectionForm.title = attachedTo ? '' : (template?.title ?? '');
    sectionForm.body = template?.body ?? '';
    sectionForm.attached_to = attachedTo;
    editingId.value = 'new';
}

function startEdit(section: CustomSection): void {
    sectionForm.clearErrors();
    sectionForm.title = section.title ?? '';
    sectionForm.body = section.body;
    sectionForm.attached_to = section.attached_to;
    editingId.value = section.id;
}

function cancelEdit(): void {
    editingId.value = null;
    sectionForm.reset();
}

function saveSection(): void {
    const options = { preserveScroll: true, onSuccess: () => cancelEdit() };
    if (editingId.value === 'new') {
        sectionForm.post(route('leagues.admin.rules.sections.store', { league: props.league.id }), options);
    } else if (typeof editingId.value === 'number') {
        sectionForm.put(route('leagues.admin.rules.sections.update', { league: props.league.id, section: editingId.value }), options);
    }
}

function removeSection(section: CustomSection): void {
    router.delete(route('leagues.admin.rules.sections.destroy', { league: props.league.id, section: section.id }), { preserveScroll: true });
}

function moveSection(section: CustomSection, direction: 'up' | 'down'): void {
    router.post(
        route('leagues.admin.rules.sections.move', { league: props.league.id, section: section.id }),
        { direction },
        { preserveScroll: true },
    );
}

const publishForm = useForm({ note: '', post_to_discord: props.hasDiscordWebhook });
const isFirstPublish = computed(() => props.pendingChanges === null);
const canPublish = computed(() => isFirstPublish.value || (props.pendingChanges?.length ?? 0) > 0);

function publish(): void {
    publishForm.post(route('leagues.admin.rules.publish', { league: props.league.id }), {
        preserveScroll: true,
        onSuccess: () => publishForm.reset('note'),
    });
}

function formatDate(value: string | null): string {
    if (!value) return '';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
}
</script>

<template>
    <LeagueDetailLayout :league="league" section="commissioner" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Rules summary · ${league.name}`" />

        <div class="flex flex-col gap-6">
            <div class="border-b border-border pb-3">
                <h2 class="text-xl font-semibold">Rules summary</h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Draft, battle format, trading and timeline come from your league settings and update themselves. Add your own sections for
                    anything the app doesn't enforce. Coaches see it on the
                    <Link :href="route('leagues.rules', { league: league.id })" class="underline underline-offset-2">Rules tab</Link>.
                </p>
            </div>

            <p v-if="flashSuccess" class="rounded-md border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-sm">{{ flashSuccess }}</p>

            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div class="flex flex-col gap-3">
                    <h3 class="text-sm font-semibold">From league settings</h3>
                    <div v-for="auto in ruleSections.filter((s) => s.auto)" :key="auto.key" class="rounded-lg border border-border bg-card p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-medium">{{ auto.title }}</p>
                            <Button size="sm" variant="outline" type="button" @click="startNew(auto.key)">Add a note</Button>
                        </div>
                        <ul class="mt-2 flex flex-col gap-1 text-sm text-muted-foreground">
                            <li v-for="item in auto.items" :key="item.label">
                                <span class="text-foreground">{{ item.label }}:</span> {{ item.value }}
                            </li>
                        </ul>
                        <div v-for="note in notesFor(auto.key)" :key="note.id" class="mt-3 border-t border-dashed border-border pt-3 text-sm">
                            <p class="whitespace-pre-line">{{ note.body }}</p>
                            <div class="mt-2 flex gap-2">
                                <Button size="sm" variant="ghost" type="button" @click="startEdit(note)">Edit note</Button>
                                <Button size="sm" variant="ghost" type="button" @click="removeSection(note)">Remove</Button>
                            </div>
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        To change these, edit
                        <Link :href="route('leagues.create-edit', { command: 'edit', league_id: league.id })" class="underline underline-offset-2"
                            >league settings</Link
                        >
                        or
                        <Link :href="route('leagues.admin.draft', { league: league.id })" class="underline underline-offset-2">draft settings</Link>.
                    </p>

                    <h3 class="mt-4 text-sm font-semibold">Your sections</h3>
                    <p v-if="standaloneSections.length === 0" class="text-sm text-muted-foreground">
                        None yet. Common ones: Tera rules, item clause, timeouts, replacements, coach expectations.
                    </p>
                    <div v-for="(section, index) in standaloneSections" :key="section.id" class="rounded-lg border border-border bg-card p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-medium">{{ section.title }}</p>
                            <div class="flex flex-wrap gap-1">
                                <Button size="sm" variant="ghost" type="button" :disabled="index === 0" @click="moveSection(section, 'up')"
                                    >Move up</Button
                                >
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    type="button"
                                    :disabled="index === standaloneSections.length - 1"
                                    @click="moveSection(section, 'down')"
                                    >Move down</Button
                                >
                                <Button size="sm" variant="outline" type="button" @click="startEdit(section)">Edit</Button>
                                <Button size="sm" variant="ghost" type="button" @click="removeSection(section)">Remove</Button>
                            </div>
                        </div>
                        <p class="mt-2 line-clamp-3 text-sm whitespace-pre-line text-muted-foreground">{{ section.body }}</p>
                    </div>

                    <form
                        v-if="editingId !== null"
                        class="flex flex-col gap-3 rounded-lg border border-primary/40 bg-card p-4"
                        @submit.prevent="saveSection"
                    >
                        <p class="font-medium">
                            {{
                                sectionForm.attached_to
                                    ? `Note under ${autoSectionTitles[sectionForm.attached_to]}`
                                    : editingId === 'new'
                                      ? 'New section'
                                      : 'Edit section'
                            }}
                        </p>
                        <div v-if="!sectionForm.attached_to" class="grid gap-1.5">
                            <Label for="rule-section-title">Title</Label>
                            <Input id="rule-section-title" v-model="sectionForm.title" maxlength="80" />
                            <InputError :message="sectionForm.errors.title" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="rule-section-body">Text</Label>
                            <Textarea id="rule-section-body" v-model="sectionForm.body" :rows="6" :maxlength="5000" />
                            <p class="text-xs text-muted-foreground">Markdown works: **bold**, lists with "- ", and links.</p>
                            <InputError :message="sectionForm.errors.body" />
                        </div>
                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="ghost" @click="cancelEdit">Cancel</Button>
                            <Button type="submit" :disabled="sectionForm.processing">Save</Button>
                        </div>
                    </form>

                    <div v-else class="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" @click="startNew()">Add section</Button>
                        <Button v-for="template in TEMPLATES" :key="template.title" type="button" variant="ghost" @click="startNew(null, template)">
                            + {{ template.title }}
                        </Button>
                    </div>
                </div>

                <aside class="flex flex-col gap-4">
                    <form class="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" @submit.prevent="publish">
                        <p class="font-medium">{{ isFirstPublish ? 'Publish the rules' : 'Changes since the last update' }}</p>
                        <p v-if="isFirstPublish" class="text-sm text-muted-foreground">
                            Publishing saves version 1. After that, coaches joining must tick that they read the rules, and each update lists what
                            changed.
                        </p>
                        <p v-else-if="!pendingChanges?.length" class="text-sm text-muted-foreground">
                            Nothing has changed since version {{ rulesVersion }}.
                        </p>
                        <ul v-else class="list-disc pl-5 text-sm">
                            <li v-for="change in pendingChanges" :key="change">{{ change }}</li>
                        </ul>
                        <template v-if="canPublish">
                            <div class="grid gap-1.5">
                                <Label for="rules-note">Note to coaches (optional)</Label>
                                <Input id="rules-note" v-model="publishForm.note" maxlength="500" />
                                <InputError :message="publishForm.errors.note" />
                            </div>
                            <div class="flex items-center gap-2">
                                <input
                                    id="rules-post-discord"
                                    v-model="publishForm.post_to_discord"
                                    type="checkbox"
                                    class="size-4 rounded border-input accent-primary"
                                    :disabled="!hasDiscordWebhook"
                                />
                                <Label for="rules-post-discord" class="font-normal">
                                    Post the changes to Discord<span v-if="!hasDiscordWebhook"> (no webhook set)</span>
                                </Label>
                            </div>
                            <Button type="submit" :disabled="publishForm.processing">
                                {{ isFirstPublish ? 'Publish rules' : 'Publish rules update' }}
                            </Button>
                        </template>
                    </form>

                    <div v-if="history.length" class="flex flex-col gap-2 rounded-lg border border-border bg-card p-4 text-sm">
                        <p class="font-medium">Version history</p>
                        <p class="text-muted-foreground">
                            {{ acknowledgedCount }} of {{ teamCount }} coaches agreed to version {{ rulesVersion }} when they joined.
                        </p>
                        <ol class="flex flex-col gap-2">
                            <li v-for="entry in history" :key="entry.version">
                                <p>Version {{ entry.version }} · {{ formatDate(entry.published_at) }}</p>
                                <ul class="list-disc pl-5 text-muted-foreground">
                                    <li v-for="change in entry.changes" :key="change">{{ change }}</li>
                                </ul>
                            </li>
                        </ol>
                    </div>
                </aside>
            </div>
        </div>
    </LeagueDetailLayout>
</template>
