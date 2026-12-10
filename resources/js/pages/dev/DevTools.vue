<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type AppPageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

interface TestUserRow {
    id: number;
    name: string;
    email: string;
    teams: number;
}

interface LeagueRow {
    id: number;
    name: string;
    status: string;
    teams: number;
    has_webhook: boolean;
}

const props = defineProps<{
    unlocked: boolean;
    tokenConfigured: boolean;
    emailDomain: string;
    currentUser: { id: number; name: string; email: string } | null;
    currentUserIsTest: boolean;
    testUsers: TestUserRow[];
    leagues: LeagueRow[];
}>();

const page = usePage<AppPageProps>();
const flashSuccess = computed(() => page.props.flash?.success ?? null);
const errors = computed(() => page.props.errors as Record<string, string | undefined>);

const unlockForm = useForm({ token: '' });
const usersForm = useForm({ count: 8 });

const fillCounts = reactive<Record<number, number>>({});
const draftActions = reactive<Record<number, number>>({});
const clearWebhooks = reactive<Record<number, boolean>>({});

function unlock(): void {
    unlockForm.post(route('dev-tools.unlock'), { onFinish: () => unlockForm.reset() });
}

function createUsers(): void {
    usersForm.post(route('dev-tools.users.store'), { preserveScroll: true });
}

function loginAs(user: TestUserRow): void {
    router.post(route('dev-tools.login-as', { user: user.id }));
}

function signOut(): void {
    router.post(route('dev-tools.sign-out'));
}

function fillLeague(league: LeagueRow): void {
    router.post(
        route('dev-tools.leagues.fill', { league: league.id }),
        { count: fillCounts[league.id] ?? 8, clear_webhooks: clearWebhooks[league.id] ?? false },
        { preserveScroll: true },
    );
}

function autoDraft(league: LeagueRow): void {
    router.post(
        route('dev-tools.leagues.autodraft', { league: league.id }),
        { actions: draftActions[league.id] ?? 10, clear_webhooks: clearWebhooks[league.id] ?? false },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <Head title="Dev tools" />
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-2">
                <p class="text-xs font-semibold tracking-wide text-amber-600 uppercase dark:text-amber-400">Dev environment only</p>
                <h1 class="text-2xl font-bold">Dev tools</h1>
                <p class="text-sm text-muted-foreground">
                    Create test coaches, sign in as any of them, and fast-forward test leagues. Test accounts use
                    <code>@{{ emailDomain }}</code> and can only be reached from this page. This page does not exist on production.
                </p>
                <p class="text-sm">
                    Signed in as:
                    <strong data-testid="dev-current-user">{{
                        props.currentUser ? `${props.currentUser.name} (${props.currentUser.email})` : 'nobody'
                    }}</strong>
                    <span v-if="props.currentUser" class="ml-2">
                        <Link :href="route('dashboard')" class="underline">Dashboard</Link>
                        <template v-if="props.currentUserIsTest">
                            ·
                            <button type="button" class="underline" @click="signOut">Sign out of test user</button>
                        </template>
                    </span>
                </p>
            </header>

            <div
                v-if="flashSuccess"
                class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300"
                role="status"
            >
                {{ flashSuccess }}
            </div>
            <div
                v-for="(message, key) in errors"
                :key="key"
                class="rounded-lg border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"
                role="alert"
            >
                {{ message }}
            </div>

            <section v-if="!props.unlocked" class="flex max-w-md flex-col gap-3">
                <h2 class="text-lg font-semibold">Unlock</h2>
                <p class="text-sm text-muted-foreground">
                    Sign in as a site admin, or enter the <code>DEV_TOOLS_TOKEN</code> for this environment.
                    <span v-if="!props.tokenConfigured">No token is set here, so only site admins can unlock.</span>
                </p>
                <form v-if="props.tokenConfigured" class="flex gap-2" @submit.prevent="unlock">
                    <Input v-model="unlockForm.token" type="password" placeholder="Token" aria-label="Dev tools token" autocomplete="off" />
                    <Button type="submit" :disabled="unlockForm.processing || unlockForm.token === ''">Unlock</Button>
                </form>
            </section>

            <template v-else>
                <section class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">Test coaches</h2>
                    <form class="flex items-end gap-2" @submit.prevent="createUsers">
                        <div class="flex flex-col gap-1.5">
                            <Label for="dev_user_count">How many</Label>
                            <Input id="dev_user_count" v-model.number="usersForm.count" type="number" min="1" max="32" class="w-24" />
                        </div>
                        <Button type="submit" :disabled="usersForm.processing">Create test coaches</Button>
                    </form>
                    <p v-if="props.testUsers.length === 0" class="text-sm text-muted-foreground">No test coaches yet.</p>
                    <table v-else class="w-full text-left text-sm">
                        <thead class="border-b text-xs text-muted-foreground uppercase">
                            <tr>
                                <th class="py-2">ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Teams</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="user in props.testUsers" :key="user.id" class="border-b last:border-0">
                                <td class="py-2">{{ user.id }}</td>
                                <td>{{ user.name }}</td>
                                <td class="text-muted-foreground">{{ user.email }}</td>
                                <td>{{ user.teams }}</td>
                                <td class="text-right">
                                    <Button size="sm" variant="outline" :data-testid="`dev-login-as-${user.id}`" @click="loginAs(user)">
                                        {{ props.currentUser?.id === user.id ? 'Signed in' : 'Sign in as' }}
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="text-xs text-muted-foreground">
                        Tip: <code>/dev/login-as/{id}?redirect=/leagues/5/draft</code> switches user and lands on a page in one step.
                    </p>
                </section>

                <section class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">Leagues</h2>
                    <p class="text-sm text-muted-foreground">
                        Create the league itself through the normal flow (signed in as a test coach), then fill it here. Helpers refuse leagues with a
                        Discord webhook unless you tick the box, which clears the webhooks first.
                    </p>
                    <table class="w-full text-left text-sm">
                        <thead class="border-b text-xs text-muted-foreground uppercase">
                            <tr>
                                <th class="py-2">ID</th>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Teams</th>
                                <th>Fill with test teams</th>
                                <th>Autodraft</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="league in props.leagues" :key="league.id" class="border-b align-top last:border-0">
                                <td class="py-2">{{ league.id }}</td>
                                <td>
                                    <Link :href="route('leagues.dashboard', { league: league.id })" class="underline">{{ league.name }}</Link>
                                    <label v-if="league.has_webhook" class="mt-1 flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                                        <input v-model="clearWebhooks[league.id]" type="checkbox" /> Remove Discord webhooks
                                    </label>
                                </td>
                                <td>{{ league.status }}</td>
                                <td>{{ league.teams }}</td>
                                <td>
                                    <div v-if="league.status === 'Registration'" class="flex gap-1">
                                        <Input
                                            v-model.number="fillCounts[league.id]"
                                            type="number"
                                            min="1"
                                            max="32"
                                            placeholder="8"
                                            class="h-8 w-16"
                                        />
                                        <Button size="sm" variant="outline" :data-testid="`dev-fill-${league.id}`" @click="fillLeague(league)"
                                            >Add</Button
                                        >
                                    </div>
                                </td>
                                <td>
                                    <div v-if="league.status === 'Staging'" class="flex gap-1">
                                        <Input
                                            v-model.number="draftActions[league.id]"
                                            type="number"
                                            min="1"
                                            max="500"
                                            placeholder="10"
                                            class="h-8 w-16"
                                        />
                                        <Button size="sm" variant="outline" :data-testid="`dev-autodraft-${league.id}`" @click="autoDraft(league)"
                                            >Run</Button
                                        >
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </template>
        </div>
    </div>
</template>
