<script setup lang="ts">
import {
  KitIconButton,
  KitMenu,
  KitMenuLabel,
  KitMenuRadioGroup,
  KitMenuRadioItem,
} from '@jwill89/shared-components-vue'
import { THEMES, isTheme, useTheme, type Theme } from '../theme'

/**
 * The color scheme, chosen from the navbar: the device's, light or dark. The button's
 * name says the current one.
 */
const NAMES: Record<Theme, string> = { system: 'Match device', light: 'Light', dark: 'Dark' }

const { theme, setTheme } = useTheme()

function pick(value: string) {
  if (isTheme(value)) {
    setTheme(value)
  }
}
</script>

<template>
  <KitMenu :label="`Theme: ${NAMES[theme]}`">
    <template #trigger>
      <KitIconButton :label="`Theme: ${NAMES[theme]}`" variant="secondary">
        <font-awesome-icon icon="fa-solid fa-palette" />
      </KitIconButton>
    </template>
    <KitMenuLabel>Theme</KitMenuLabel>
    <KitMenuRadioGroup :model-value="theme" label="Theme" @update:model-value="pick">
      <KitMenuRadioItem v-for="name in THEMES" :key="name" :value="name">
        {{ NAMES[name] }}
      </KitMenuRadioItem>
    </KitMenuRadioGroup>
  </KitMenu>
</template>
