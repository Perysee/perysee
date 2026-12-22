/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */
import { onBeforeUnmount, ref, watch } from "vue";
import { pollReport } from "./report-poll.mjs";

/**
 * The status of a funnel or journey calculation, kept fresh while it runs. `props.job` is what the page was rendered
 * with; a new one (another period, a refresh) replaces it and restarts the polling.
 */
export function useReportJob(props) {
    const status = ref(props.job);
    const pollError = ref(false);
    let stop = () => {};
    let controller;
    const fetchStatus = async () => {
        controller?.abort();
        controller = new AbortController();
        const response = await fetch(props.reportLinks.status, { signal: controller.signal, headers: { Accept: "application/json" } });
        if (!response.ok) throw Error(String(response.status));

        return response.json();
    };
    watch(
        () => props.job,
        (job) => {
            stop();
            status.value = job;
            pollError.value = false;
            if (!job || ["ready", "error"].includes(job.status)) return;
            stop = pollReport({
                fetchStatus,
                onStatus: (value) => {
                    status.value = value;
                    pollError.value = false;
                },
                onError: (final) => {
                    pollError.value = final ? "final" : true;
                },
            });
        },
        { immediate: true },
    );
    onBeforeUnmount(() => {
        stop();
        controller?.abort();
    });

    return { status, pollError };
}
