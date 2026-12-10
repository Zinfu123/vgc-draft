/**
 * Loads the vendored NCP VGC Damage Calculator engine (public/vendor/ncp-calc) once per page
 * in a hidden iframe, so its globals and jQuery stay out of the app.
 */

/** Stat keys used by the NCP calculator engine. */
export type NcpStat = 'hp' | 'at' | 'df' | 'sa' | 'sd' | 'sp';

export interface NcpSet {
    species: string[];
    nature: string;
    ability: string;
    item: string;
    tera: string;
    invest: Partial<Record<NcpStat, number>>;
    boosts?: Partial<Record<NcpStat, number>>;
}

export interface NcpRequest {
    gen: number;
    move: string;
    attacker: NcpSet;
    defender: NcpSet;
    field: Record<string, unknown>;
}

export interface NcpResult {
    text: string;
    minPercent: number;
    maxPercent: number;
    category: string;
}

export interface NcpEngine {
    ncpReady?: boolean;
    ncpCalculate: (request: NcpRequest) => NcpResult;
    ncpLists: (gen: number) => { items: string[]; abilities: string[] };
}

const NCP_HOST_URL = '/vendor/ncp-calc/host.html';

let enginePromise: Promise<NcpEngine> | null = null;

export function loadNcpEngine(): Promise<NcpEngine> {
    if (enginePromise) {
        return enginePromise;
    }

    enginePromise = new Promise<NcpEngine>((resolve, reject) => {
        const frame = document.createElement('iframe');
        frame.src = NCP_HOST_URL;
        frame.title = 'Damage calculator engine';
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        frame.style.display = 'none';
        frame.addEventListener('load', () => {
            const win = frame.contentWindow as (Window & Partial<NcpEngine>) | null;
            if (win?.ncpReady && win.ncpCalculate && win.ncpLists) {
                resolve(win as unknown as NcpEngine);
            } else {
                reject(new Error('Calculator engine did not start'));
            }
        });
        frame.addEventListener('error', () => reject(new Error('Calculator engine failed to load')));
        document.body.appendChild(frame);
    }).catch((error: unknown) => {
        enginePromise = null;
        throw error;
    });

    return enginePromise;
}
