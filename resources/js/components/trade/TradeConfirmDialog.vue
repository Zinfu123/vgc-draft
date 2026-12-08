<script setup lang="ts">
import TradeSwap from '@/components/trade/TradeSwap.vue';
import type { TradeMon } from '@/components/trade/tradeTypes';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

withDefaults(
    defineProps<{
        title: string;
        description: string;
        confirmLabel: string;
        give: TradeMon[];
        get: TradeMon[];
        givePoints?: number;
        getPoints?: number;
        processing?: boolean;
    }>(),
    { givePoints: 0, getPoints: 0, processing: false },
);

const open = defineModel<boolean>('open', { required: true });

defineEmits<{ confirm: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>
            <TradeSwap give-label="You give" get-label="You get" :give="give" :get="get" :give-points="givePoints" :get-points="getPoints" />
            <DialogFooter class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <Button variant="outline" :disabled="processing" @click="open = false">Go back</Button>
                <Button :disabled="processing" @click="$emit('confirm')">{{ confirmLabel }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
