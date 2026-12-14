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

// Nuxt UI components that modules can use. Nuxt UI imports components at compile time, so they are not
// registered globally: a module's compiled script could not find them with resolveComponent("UCard").
// The application registers this list once, and the module guide tells authors to stay within it.
import UAlert from "@nuxt/ui/components/Alert.vue";
import UBadge from "@nuxt/ui/components/Badge.vue";
import UButton from "@nuxt/ui/components/Button.vue";
import UCard from "@nuxt/ui/components/Card.vue";
import UChatMessage from "@nuxt/ui/components/ChatMessage.vue";
import UChatMessages from "@nuxt/ui/components/ChatMessages.vue";
import UChatPrompt from "@nuxt/ui/components/ChatPrompt.vue";
import UChatPromptSubmit from "@nuxt/ui/components/ChatPromptSubmit.vue";
import UCheckbox from "@nuxt/ui/components/Checkbox.vue";
import UColorPicker from "@nuxt/ui/components/ColorPicker.vue";
import UEmpty from "@nuxt/ui/components/Empty.vue";
import UFileUpload from "@nuxt/ui/components/FileUpload.vue";
import UFormField from "@nuxt/ui/components/FormField.vue";
import UIcon from "@nuxt/ui/components/Icon.vue";
import UInput from "@nuxt/ui/components/Input.vue";
import UModal from "@nuxt/ui/components/Modal.vue";
import UPagination from "@nuxt/ui/components/Pagination.vue";
import UPopover from "@nuxt/ui/components/Popover.vue";
import USelect from "@nuxt/ui/components/Select.vue";
import USeparator from "@nuxt/ui/components/Separator.vue";
import USlideover from "@nuxt/ui/components/Slideover.vue";
import USwitch from "@nuxt/ui/components/Switch.vue";
import UTextarea from "@nuxt/ui/components/Textarea.vue";
import UTooltip from "@nuxt/ui/components/Tooltip.vue";

export const moduleComponents = {
    UAlert,
    UBadge,
    UButton,
    UCard,
    UChatMessage,
    UChatMessages,
    UChatPrompt,
    UChatPromptSubmit,
    UCheckbox,
    UColorPicker,
    UEmpty,
    UFileUpload,
    UFormField,
    UIcon,
    UInput,
    UModal,
    UPagination,
    UPopover,
    USelect,
    USeparator,
    USlideover,
    USwitch,
    UTextarea,
    UTooltip,
};

/**
 * Registers the components above on the Vue application so a module can reach them with resolveComponent.
 */
export function registerModuleComponents(app) {
    for (const [name, component] of Object.entries(moduleComponents)) {
        app.component(name, component);
    }

    return app;
}
