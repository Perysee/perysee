import { test } from "node:test";
import assert from "node:assert/strict";
import { accountItems, initialsOf, liveEntry, manageItems, settingsItems, siteMenus, workspaceName } from "../../resources/js/top-nav.mjs";

const href = (key) => `/sites/1/${key}`;

test("a site has three section menus, each report carrying a one-line description", () => {
    const menus = siteMenus({ href, active: () => false });

    assert.deepEqual(
        menus.map((menu) => menu.label),
        ["Traffic", "Audience", "Behavior"],
    );
    for (const item of menus.flatMap((menu) => menu.items)) {
        assert.ok(item.description.length > 10, `${item.label} says what it shows`);
        assert.ok(!item.description.includes("\n"), `${item.label} fits on one line`);
        assert.equal(item.to, href(item.key));
    }
});

test("the menu of the report you are on is marked active, the others are not", () => {
    const menus = siteMenus({ href, active: (key) => key === "funnels" });

    assert.deepEqual(
        menus.map((menu) => menu.active),
        [false, false, true],
    );
    assert.equal(menus[2].items.find((item) => item.key === "funnels").active, true);
});

test("the Traffic menu opens on the overview report, which has its own address", () => {
    const menus = siteMenus({ href: (key) => (key === "overview" ? "/sites/1/overview" : `/sites/1/${key}`), active: () => false });

    assert.equal(menus[0].items[0].key, "overview");
    assert.equal(menus[0].items[0].to, "/sites/1/overview");
});

test("Live is a plain link to the recent activity, not a menu", () => {
    const entry = liveEntry({ href, active: (key) => key === "realtime" });

    assert.equal(entry.to, "/sites/1/realtime");
    assert.equal(entry.label, "Live");
    assert.equal(entry.active, true);
    assert.equal(entry.items, undefined);
});

const links = {
    health: "/health",
    "health.audit": "/health/audit",
    settings: "/settings",
    "settings.mail": "/settings/mail",
    "settings.license": "/settings/license",
    "settings.security": "/settings/security",
    modules: "/settings/modules",
};

test("the settings menu lists the administration pages, and marks the one you are on", () => {
    const items = settingsItems({ links, screen: "settings.mail", attention: false });

    assert.deepEqual(
        items.map((item) => item.label),
        ["Instance health", "Configuration audit", "Instance settings", "Mail", "License", "Security"],
    );
    assert.equal(items.find((item) => item.active).label, "Mail");
});

test("Instance health says it needs attention when the instance does", () => {
    assert.equal(settingsItems({ links, screen: "x", attention: true })[0].flag, "[!]");
    assert.equal(settingsItems({ links, screen: "x", attention: false })[0].flag, undefined);
});

test("the settings menu does not list a page whose link is missing", () => {
    const { "settings.mail": _mail, ...without } = links;

    assert.ok(!settingsItems({ links: without, screen: "x", attention: false }).some((item) => item.label === "Mail"));
});

test("the manage menu of a site follows what the person may do", () => {
    const siteLinks = { tracking: "/t", sharing: "/s", "api-tokens": "/a", team: "/m", edit: "/e" };
    const all = manageItems({ siteLinks, screen: "sites.team", canShare: true, canManageApiTokens: true, canUpdate: true });
    assert.deepEqual(
        all.map((item) => item.label),
        ["Tracking setup", "Sharing", "API access", "Team", "Site settings"],
    );
    assert.equal(all.find((item) => item.active).label, "Team");

    const member = manageItems({ siteLinks, screen: "x", canShare: false, canManageApiTokens: false, canUpdate: false });
    assert.deepEqual(
        member.map((item) => item.label),
        ["Tracking setup", "Team"],
    );

    // A client reads the statistics only: no setup, no team (ADR 017).
    const client = manageItems({ siteLinks, screen: "x", canSeeSetup: false, canShare: false, canManageApiTokens: false, canUpdate: false });
    assert.deepEqual(client, []);
});

const account = (extra = {}) => ({
    auth: { name: "Alex Martin", email: "alex@example.test", is_admin: true },
    links: { ...links, "password.edit": "/account/password", "account.security": "/account/security", logout: "/logout" },
    docsUrl: "https://docs.example.test",
    repositoryUrl: "https://github.example.test/perysee",
    attention: false,
    dark: false,
    onTheme: () => {},
    onSignOut: () => {},
    ...extra,
});
const labels = (groups) => groups.map((group) => group.map((item) => item.label));

test("the avatar menu names the person and their role first, then the account, the instance, the help and the way out", () => {
    const groups = accountItems(account());

    assert.deepEqual(labels(groups), [
        ["Alex Martin · admin"],
        ["Password", "Security", "Modules", "Settings", "Instance health"],
        ["Documentation", "Source code", "Dark mode"],
        ["Sign out"],
    ]);
    assert.equal(groups[0][0].type, "label");
});

test("a member sees the account entries only, and the role says member", () => {
    const groups = accountItems(account({ auth: { name: "Bo Lee", email: "bo@example.test", is_admin: false } }));

    assert.deepEqual(labels(groups), [["Bo Lee · member"], ["Password", "Security"], ["Documentation", "Source code", "Dark mode"], ["Sign out"]]);
});

test("a client of the portal is named a client and gets no link to the documentation or the source of Perysee", () => {
    const groups = accountItems(account({ auth: { name: "Cy Client", email: "cy@example.test", is_admin: false, portal: true } }));

    assert.deepEqual(labels(groups), [["Cy Client · client"], ["Password", "Security"], ["Dark mode"], ["Sign out"]]);
});

test("every entry that leads somewhere says what it holds, and Instance health turns amber when it needs attention", () => {
    const [, instance] = accountItems(account({ attention: true }));

    for (const item of instance) assert.ok(item.description, `${item.label} has a line saying what it is`);
    assert.equal(instance.find((item) => item.label === "Instance health").color, "warning");
    assert.equal(accountItems(account())[1].find((item) => item.label === "Instance health").color, undefined);
});

test("the theme entry names the mode it leads to, and the documentation and repository open elsewhere", () => {
    const light = accountItems(account())[2];
    const dark = accountItems(account({ dark: true }))[2];

    assert.equal(light[2].label, "Dark mode");
    assert.equal(dark[2].label, "Light mode");
    assert.equal(light[0].target, "_blank");
    assert.equal(typeof light[2].onSelect, "function");
});

test("without a documentation or repository address the entries are not offered", () => {
    const labelsOf = labels(accountItems(account({ docsUrl: null, repositoryUrl: null })));

    assert.deepEqual(labelsOf[2], ["Dark mode"]);
});

test("initials and workspace name come from the person's name", () => {
    assert.equal(initialsOf("Alex Martin"), "AM");
    assert.equal(initialsOf("ada"), "A");
    assert.equal(workspaceName("Alex Martin"), "Alex's workspace");
    assert.equal(workspaceName("Bo"), "Bo's workspace");
});
