<script setup lang="ts">
import { KitButton, KitPageHeader } from '@jwill89/shared-components-vue'
</script>

<template>
  <div>
    <KitPageHeader
      title="404"
      description="There is no page at this address. It may have moved, or the link may be wrong."
    />
    <KitButton :to="{ path: '/' }" variant="primary">
      <template #icon><font-awesome-icon icon="fa-solid fa-images" /></template>
      Go to the gallery
    </KitButton>
  </div>
</template>
