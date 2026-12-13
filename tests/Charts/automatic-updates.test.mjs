import { test } from "node:test";
import assert from "node:assert/strict";
import { channelRows, windowLabel } from "../../resources/js/automatic-updates.mjs";

test("the update window reads as two hours on the clock, across midnight too", () => {
    assert.equal(windowLabel(3, 2), "03:00 – 05:00");
    assert.equal(windowLabel(23, 2), "23:00 – 01:00");
});

test("each usable channel gives a row, ticked with its target when the settings already send to it", () => {
    const available = [
        { key: "core.mail", label: "E-mail" },
        { key: "notify-channels.slack", label: "Slack" },
    ];
    const rows = channelRows(available, [
        { key: "core.mail", target: "ops@example.com" },
        { key: "core.mail", target: "cto@example.com" },
        { key: "gone.channel", target: "x" },
    ]);

    assert.deepEqual(rows, [
        { key: "core.mail", label: "E-mail", on: true, target: "ops@example.com" },
        { key: "core.mail", label: "E-mail", on: true, target: "cto@example.com" },
        { key: "notify-channels.slack", label: "Slack", on: false, target: "" },
    ]);
});
