import { computed, onBeforeUnmount, onMounted, ref, type Ref } from 'vue';

export interface QuietHoursSettings {
    quiet_hours_enabled?: boolean;
    quiet_hours_start?: string | null;
    quiet_hours_end?: string | null;
    quiet_hours_timezone?: string | null;
}

const minutesFromTimeString = (value: string | null | undefined): number | null => {
    if (!value) return null;
    const match = /^(\d{1,2}):(\d{2})/.exec(value);
    if (!match) return null;
    const hour = Number(match[1]);
    const minute = Number(match[2]);
    if (Number.isNaN(hour) || Number.isNaN(minute)) return null;
    return hour * 60 + minute;
};

const currentMinutesInZone = (timezone: string, atMs: number): number => {
    try {
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: timezone,
            hour12: false,
            hour: '2-digit',
            minute: '2-digit',
        }).formatToParts(new Date(atMs));
        let hour = 0;
        let minute = 0;
        for (const part of parts) {
            if (part.type === 'hour') hour = Number(part.value);
            if (part.type === 'minute') minute = Number(part.value);
        }
        return hour * 60 + minute;
    } catch {
        const d = new Date(atMs);
        return d.getHours() * 60 + d.getMinutes();
    }
};

/**
 * Whether the draft's quiet hours window is active right now, re-checked every 30 seconds.
 */
export function useQuietHours(settings: Ref<QuietHoursSettings | null | undefined>) {
    const clock = ref(Date.now());
    let tickId: number | null = null;

    onMounted(() => {
        tickId = window.setInterval(() => {
            clock.value = Date.now();
        }, 30 * 1000);
    });

    onBeforeUnmount(() => {
        if (tickId !== null) {
            window.clearInterval(tickId);
            tickId = null;
        }
    });

    const isQuietHoursActive = computed(() => {
        if (!settings.value?.quiet_hours_enabled) return false;
        const start = minutesFromTimeString(settings.value.quiet_hours_start);
        const end = minutesFromTimeString(settings.value.quiet_hours_end);
        if (start === null || end === null || start === end) return false;
        const current = currentMinutesInZone(settings.value.quiet_hours_timezone || 'America/New_York', clock.value);
        return start < end ? current >= start && current < end : current >= start || current < end;
    });

    return { isQuietHoursActive };
}
