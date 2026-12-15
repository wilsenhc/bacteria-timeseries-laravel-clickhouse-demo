<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Building2 } from '@lucide/vue';
import { computed } from 'vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useSidebar } from '@/components/ui/sidebar';
import { select } from '@/routes/organizations';

const page = usePage();
const { state, isMobile } = useSidebar();
const isCollapsed = computed(
    () => state.value === 'collapsed' && !isMobile.value,
);

const switchOrganization = (value: unknown) => {
    if (typeof value !== 'string' || value === '') {
        return;
    }

    router.post(
        select.url(),
        { organization_id: Number(value) },
        { preserveScroll: true },
    );
};
</script>

<template>
    <div
        v-if="page.props.organizationSwitch.options.length > 0"
        :class="isCollapsed ? 'flex pb-2' : 'px-2 pb-2'"
    >
        <p v-if="!isCollapsed" class="tech mb-1.5 px-1 uppercase">
            Organization
        </p>
        <Select
            :model-value="
                page.props.organizationSwitch.selected
                    ? String(page.props.organizationSwitch.selected.id)
                    : undefined
            "
            @update:model-value="switchOrganization"
        >
            <SelectTrigger
                :class="
                    isCollapsed
                        ? 'size-8 shrink-0 justify-center border-transparent p-0 shadow-none hover:bg-sidebar-accent hover:text-sidebar-accent-foreground [&>svg:last-child]:hidden'
                        : 'w-full'
                "
                size="sm"
                :aria-label="
                    isCollapsed
                        ? `Organization: ${page.props.organizationSwitch.selected?.name ?? 'Select organization'}`
                        : 'Selected organization'
                "
                :title="
                    isCollapsed
                        ? (page.props.organizationSwitch.selected?.name ??
                          'Select organization')
                        : undefined
                "
            >
                <Building2 class="size-4 shrink-0" />
                <SelectValue
                    v-if="!isCollapsed"
                    placeholder="Select organization"
                />
            </SelectTrigger>
            <SelectContent
                :side="isCollapsed ? 'right' : 'bottom'"
                :side-offset="isCollapsed ? 14 : 4"
            >
                <SelectItem
                    v-for="organization in page.props.organizationSwitch
                        .options"
                    :key="organization.id"
                    :value="String(organization.id)"
                >
                    {{ organization.name }}
                </SelectItem>
            </SelectContent>
        </Select>
    </div>
</template>
