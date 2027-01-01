import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";

const page = readFileSync(new URL("../../resources/js/Components/SiteOnboardingPage.vue", import.meta.url), "utf8");

test("the setup steps are three bars, each named and numbered, as designed", () => {
    assert.doesNotMatch(page, /UStepper/);
    assert.match(page, /<ol aria-label="Steps" class="grid grid-cols-3/);
    assert.match(page, /\{\{ index \+ 1 \}\}\. \{\{ item\.label \}\}/);
    assert.match(page, /:aria-current="step === item\.key \? 'step' : undefined"/);
});
