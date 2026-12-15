<script setup lang="ts">
import { KitDisclosure } from '@jwill89/shared-components-vue'
import { useGalleryStore } from '../stores/gallery'
import { colorToTagClass } from '../constants/categories'

/**
 * What the tag colors mean, folded until asked for.
 *
 * A tag's category is chosen explicitly — from the Tags page's category
 * dropdown, or by the Danbooru importer's category map, by id — and never typed
 * as a name prefix, so the color legend is all the help there is to give.
 */
const store = useGalleryStore()
</script>

<template>
  <KitDisclosure summary="What the tag colors mean">
    <div class="stack stack-tight">
      <p class="note">
        Every tag belongs to a category, and the category sets its color. Tag names are stored in
        lowercase.
      </p>
      <dl class="legend-list">
        <div v-for="cat in store.categories" :key="cat.categoryId" class="legend-row">
          <dt>
            <span class="tag-chip" :class="colorToTagClass(cat.color)">{{ cat.categoryName }}</span>
          </dt>
          <dd>{{ cat.description }}</dd>
        </div>
      </dl>
    </div>
  </KitDisclosure>
</template>

<style scoped>
.legend-list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
}

.legend-row {
  display: grid;
  grid-template-columns: 7rem minmax(0, 1fr);
  gap: var(--sp-3);
  align-items: baseline;
}

.legend-row dd {
  margin: 0;
  font-size: var(--t-sm);
  color: var(--text-2);
}

@media (width < 481px) {
  .legend-row {
    grid-template-columns: minmax(0, 1fr);
    gap: 2px;
  }
}
</style>
