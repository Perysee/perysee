// Helpers of the automatic updates settings (AutomaticUpdatesCard.vue).

/** "03:00 – 05:00" for a window that starts at 3 and lasts two hours. */
export function windowLabel(hour, length = 2) {
    const pad = (value) => String(value % 24).padStart(2, "0") + ":00";

    return `${pad(hour)} – ${pad(hour + length)}`;
}

/**
 * One row per usable channel, ticked with its target when the settings already send to it; a channel chosen twice
 * (two addresses) gives two rows.
 */
export function channelRows(available, chosen) {
    const rows = [];
    for (const channel of available ?? []) {
        const targets = (chosen ?? []).filter((item) => item.key === channel.key).map((item) => item.target);
        for (const target of targets.length ? targets : [""]) {
            rows.push({ key: channel.key, label: channel.label, on: target !== "", target });
        }
    }

    return rows;
}
