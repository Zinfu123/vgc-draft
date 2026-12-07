<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { type AppPageProps, type BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

interface VersionGroupRef {
    id: number;
    name: string;
    slug: string;
    generation: number;
}

interface ManagedTemplate {
    id: number;
    name: string;
    slug: string;
    is_published: boolean;
    rows_count: number;
    version_group: string | null;
    updated_at: string | null;
}

defineProps<{
    templates: ManagedTemplate[];
    versionGroups: VersionGroupRef[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Pool templates', href: '/pool-templates' },
    { title: 'Manage', href: '/pool-templates/manage' },
];

const page = usePage<AppPageProps>();
const flashSuccess = computed(() => page.props.flash?.success ?? null);

const importForm = useForm<{
    csv_file: File | null;
    name: string;
    slug: string;
    version_group_id: number | null;
    replace: boolean;
    publish: boolean;
}>({ csv_file: null, name: '', slug: '', version_group_id: null, replace: false, publish: true });

const copyForm = useForm<{
    league_id: number | null;
    name: string;
    slug: string;
    version_group_id: number | null;
    replace: boolean;
    publish: boolean;
}>({ league_id: null, name: '', slug: '', version_group_id: null, replace: false, publish: true });

const selectClass =
    'h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring dark:bg-background';

function onFileChange(event: Event): void {
    importForm.csv_file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function submitImport(): void {
    importForm.post(route('pool-templates.manage.import'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => importForm.reset(),
    });
}

function submitCopy(): void {
    copyForm.post(route('pool-templates.manage.from-league'), {
        preserveScroll: true,
        onSuccess: () => copyForm.reset(),
    });
}

function togglePublished(template: ManagedTemplate): void {
    router.patch(route('pool-templates.manage.published', { template: template.id }), { is_published: !template.is_published }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Manage pool templates" />
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-10 px-4 py-8 sm:px-6 lg:px-8">
            <div>
                <h1 class="mb-2 text-2xl font-bold">Manage pool templates</h1>
                <p class="text-sm text-muted-foreground">
                    Upload a CSV or copy an existing league's pool to create a template that leagues can apply from their Pokémon Pool page.
                </p>
            </div>

            <div
                v-if="flashSuccess"
                class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300"
                role="status"
            >
                {{ flashSuccess }}
            </div>

            <section class="flex flex-col gap-4">
                <h2 class="text-lg font-semibold">Upload a CSV</h2>
                <p class="text-sm text-muted-foreground">One row per Pokémon: <code>nationaldex_id,cost</code>. A header row is optional.</p>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submitImport">
                    <div class="flex flex-col gap-1.5 sm:col-span-2">
                        <Label for="csv_file">CSV file</Label>
                        <Input id="csv_file" type="file" accept=".csv,text/csv" @change="onFileChange" />
                        <p v-if="importForm.errors.csv_file" class="text-sm text-destructive">{{ importForm.errors.csv_file }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="import_name">Template name</Label>
                        <Input id="import_name" v-model="importForm.name" placeholder="VGC 2027 starter pool" />
                        <p v-if="importForm.errors.name" class="text-sm text-destructive">{{ importForm.errors.name }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="import_slug">Slug (optional)</Label>
                        <Input id="import_slug" v-model="importForm.slug" placeholder="Generated from the name" />
                        <p v-if="importForm.errors.slug" class="text-sm text-destructive">{{ importForm.errors.slug }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="import_version_group">Game version</Label>
                        <select id="import_version_group" v-model="importForm.version_group_id" :class="selectClass">
                            <option :value="null">Newest version</option>
                            <option v-for="vg in versionGroups" :key="vg.id" :value="vg.id">{{ vg.name }}</option>
                        </select>
                    </div>
                    <div class="flex flex-col justify-end gap-2">
                        <label class="flex items-center gap-2 text-sm">
                            <Checkbox v-model="importForm.replace" /> Replace existing template with this slug
                        </label>
                        <label class="flex items-center gap-2 text-sm"> <Checkbox v-model="importForm.publish" /> Publish to the catalog </label>
                    </div>
                    <div class="sm:col-span-2">
                        <Button type="submit" :disabled="importForm.processing || !importForm.csv_file || importForm.name.trim() === ''">
                            Upload template
                        </Button>
                    </div>
                </form>
            </section>

            <section class="flex flex-col gap-4">
                <h2 class="text-lg font-semibold">Copy a league's pool</h2>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submitCopy">
                    <div class="flex flex-col gap-1.5">
                        <Label for="copy_league">League ID</Label>
                        <Input id="copy_league" v-model.number="copyForm.league_id" type="number" min="1" />
                        <p v-if="copyForm.errors.league_id" class="text-sm text-destructive">{{ copyForm.errors.league_id }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="copy_name">Template name</Label>
                        <Input id="copy_name" v-model="copyForm.name" placeholder="Spring 2027 mirror" />
                        <p v-if="copyForm.errors.name" class="text-sm text-destructive">{{ copyForm.errors.name }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="copy_slug">Slug (optional)</Label>
                        <Input id="copy_slug" v-model="copyForm.slug" placeholder="Generated from the name" />
                        <p v-if="copyForm.errors.slug" class="text-sm text-destructive">{{ copyForm.errors.slug }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="copy_version_group">Game version</Label>
                        <select id="copy_version_group" v-model="copyForm.version_group_id" :class="selectClass">
                            <option :value="null">The league's game</option>
                            <option v-for="vg in versionGroups" :key="vg.id" :value="vg.id">{{ vg.name }}</option>
                        </select>
                    </div>
                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm">
                            <Checkbox v-model="copyForm.replace" /> Replace existing template with this slug
                        </label>
                        <label class="flex items-center gap-2 text-sm"> <Checkbox v-model="copyForm.publish" /> Publish to the catalog </label>
                    </div>
                    <div class="sm:col-span-2">
                        <Button type="submit" :disabled="copyForm.processing || !copyForm.league_id || copyForm.name.trim() === ''">Copy pool</Button>
                    </div>
                </form>
            </section>

            <section class="flex flex-col gap-4">
                <h2 class="text-lg font-semibold">All templates</h2>
                <p v-if="templates.length === 0" class="text-sm text-muted-foreground">No templates yet.</p>
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="template in templates"
                        :key="template.id"
                        class="flex flex-col gap-2 rounded-lg border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div>
                            <p class="font-medium">
                                {{ template.name }}
                                <span v-if="!template.is_published" class="ml-2 rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                                    >Hidden</span
                                >
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ template.slug }} · {{ template.version_group ?? 'No version' }} · {{ template.rows_count }} Pokémon
                            </p>
                        </div>
                        <Button size="sm" variant="outline" @click="togglePublished(template)">
                            {{ template.is_published ? 'Hide' : 'Publish' }}
                        </Button>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
