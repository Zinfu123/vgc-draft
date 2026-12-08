<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ExternalLink } from 'lucide-vue-next';

const props = defineProps<{
    teamName: string;
    /** Paste editor link for this side, when the viewer may edit it. */
    editorHref: string | null;
    /** The viewer edits on the team's behalf (league admin). */
    editingAsAdmin: boolean;
    side: { public_id: string; has_data: boolean } | null;
    isSetCompleted: boolean;
}>();
</script>

<template>
    <div class="rounded-lg border border-border p-4">
        <p class="mb-2 text-sm font-medium">{{ props.teamName }}</p>
        <template v-if="props.editorHref">
            <p class="mb-3 text-xs text-muted-foreground">
                {{
                    props.editingAsAdmin
                        ? "Build this team's paste on their behalf (moves, items, EVs)."
                        : 'Build your team paste with moves, items, and EVs.'
                }}
            </p>
            <Link
                :href="props.editorHref"
                class="inline-flex items-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90"
            >
                Open paste editor
                <ExternalLink class="size-3" />
            </Link>
        </template>
        <Link
            v-else-if="props.side?.has_data && props.isSetCompleted"
            :href="'/pokepaste/' + props.side.public_id"
            class="inline-flex items-center gap-1 text-sm text-primary hover:underline"
        >
            View paste <ExternalLink class="size-3" />
        </Link>
        <p v-else-if="props.side?.has_data" class="text-sm text-muted-foreground italic">Submitted — visible after match</p>
        <p v-else class="text-sm text-muted-foreground italic">No paste submitted</p>
    </div>
</template>
