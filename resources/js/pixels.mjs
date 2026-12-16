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

// The address of a pixel and the code to paste. A page pixel is the fallback of the tracking snippet for visitors
// without JavaScript, so it sits in <noscript>; elsewhere a plain image works where no script can run.
export function pixelAddress(base, pixel) {
    return `${String(base ?? "").replace(/\/+$/, "")}/p/${pixel.token}.gif`;
}

export function pixelCode(base, pixel, campaign = "") {
    const name = String(campaign ?? "").trim();
    const query = name === "" ? "" : `?c=${encodeURIComponent(name)}`;
    const image = `<img src="${pixelAddress(base, pixel)}${query}" width="1" height="1" alt="" style="border:0">`;
    return pixel.purpose === "page" ? `<noscript>${image}</noscript>` : image;
}

/** The contact attribute that says a recipient agreed to the measurement of their opens, set by the signup form. */
export const CONSENT_ATTRIBUTE = "TRACKING_CONSENT";

/**
 * Sending tools whose templates can show a block to some contacts only: the pixel is then loaded by the recipients
 * who agreed, and by nobody else. "Other" leaves the condition to the person, with a reminder.
 */
export const SENDERS = [
    { value: "brevo", label: "Brevo", wrap: (image) => `{% if contact.${CONSENT_ATTRIBUTE} %}${image}{% endif %}` },
    { value: "mailchimp", label: "Mailchimp", wrap: (image) => `*|IF:${CONSENT_ATTRIBUTE}=yes|*${image}*|END:IF|*` },
    { value: "mailerlite", label: "MailerLite", wrap: (image) => `{% if subscriber.${CONSENT_ATTRIBUTE.toLowerCase()} == 'yes' %}${image}{% endif %}` },
    { value: "other", label: "Another tool", wrap: (image) => `<!-- Only for the recipients who agreed (${CONSENT_ATTRIBUTE} = yes) -->\n${image}` },
];

/** The code of an e-mail pixel for one sending tool, shown only to the recipients who agreed. */
export function senderCode(base, pixel, sender, campaign = "") {
    const image = pixelCode(base, pixel, campaign);
    const found = SENDERS.find((entry) => entry.value === sender);
    return found ? found.wrap(image) : image;
}

/** The sentence of the checkbox of a signup form, by which a subscriber agrees to the measurement of their opens. */
export function consentText(lang, brand) {
    const name = String(brand ?? "").trim();
    if (lang === "fr") {
        if (name === "") {
            return "J’accepte que nous mesurions l’ouverture de nos e-mails, sans cookie, à des fins statistiques uniquement.";
        }
        const elided = /^[aeiouyàâäéèêëîïôöùûüh]/i.test(name) ? `qu’${name}` : `que ${name}`;
        return `J’accepte ${elided} mesure l’ouverture de ses e-mails, sans cookie, à des fins statistiques uniquement.`;
    }
    if (name === "") {
        return "I agree that we measure whether I open our e-mails, without cookies, for statistics only.";
    }
    return `I agree that ${name} measures whether I open its e-mails, without cookies, for statistics only.`;
}
