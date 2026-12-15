<script setup lang="ts">
import { computed } from 'vue'
import { KitIconButton } from '@jwill89/shared-components-vue'
import { useGalleryStore, type MediaItem } from '../stores/gallery'
import { useFavoritesStore } from '../stores/favorites'
import { thumbnailBaseName, thumbnailUrl } from '../constants/thumbnails'

const props = defineProps<{
  item: MediaItem
}>()

const emit = defineEmits<{
  click: [id: number]
}>()

const store = useGalleryStore()
const favorites = useFavoritesStore()

const baseName = computed(() => thumbnailBaseName(props.item.fileName))
const thumbnailPath = computed(() => thumbnailUrl(props.item.fileName))
const thumbnail2xPath = computed(() => thumbnailUrl(props.item.fileName, '2x'))

const isAnimated = computed(() => {
  if (props.item.mediaType === 'video') {
    return true
  }
  const ext = props.item.fileName.split('.').pop()?.toLowerCase()
  return ext === 'gif'
})

const isFav = computed(() => favorites.isFavorite(props.item.mediaId))

/** Descriptive text for the thumbnail / its link (filenames are all we have). */
const altText = computed(() => {
  const kind = props.item.mediaType === 'video' ? 'Video' : 'Image'
  return `${kind}: ${baseName.value}`
})

function toggleFavorite(e: Event) {
  e.stopPropagation()
  void favorites.toggle(props.item.mediaId)
}

/** Activate the card (Enter / Space) for keyboard users, mirroring a click. */
function onCardKey(e: KeyboardEvent) {
  e.preventDefault()
  emit('click', props.item.mediaId)
}
</script>

<template>
  <div
    class="gallery-card"
    role="link"
    tabindex="0"
    :aria-label="altText"
    @click="emit('click', item.mediaId)"
    @keydown.enter="onCardKey"
    @keydown.space="onCardKey"
  >
    <div class="gallery-card-inner">
      <div class="gallery-card-thumb">
        <div class="gallery-card-img-wrap">
          <img
            :class="['gallery-card-img', { 'thumb-blur': store.blurThumbnails }]"
            :src="thumbnailPath"
            :srcset="`${thumbnail2xPath} 2x`"
            :alt="altText"
          />
        </div>
        <!-- Animated badge (videos and GIFs) -->
        <span v-if="isAnimated" class="gallery-card-badge">
          <font-awesome-icon
            :icon="item.mediaType === 'video' ? 'fa-solid fa-film' : 'fa-solid fa-play'"
          />
        </span>
        <!-- Favorite heart -->
        <KitIconButton
          class="gallery-card-heart"
          :label="isFav ? 'Remove from favorites' : 'Add to favorites'"
          size="small"
          :pressed="isFav"
          @click="toggleFavorite"
        >
          <font-awesome-icon :icon="isFav ? 'fa-solid fa-heart' : 'fa-regular fa-heart'" />
        </KitIconButton>
      </div>
    </div>
  </div>
</template>

<style scoped>
.gallery-card {
  position: relative;
  border-radius: 6px;
  cursor: pointer;

  /* Skip rendering/layout for off-screen cards. Keeps paint & layout cost
     roughly constant as the infinite-scroll list grows. The intrinsic size
     hint matches the 200px card height so the scrollbar stays stable. */
  content-visibility: auto;
  contain-intrinsic-size: 200px 200px;
}

.gallery-card:focus-visible {
  outline: 2px solid var(--focus);
  outline-offset: 2px;
  border-radius: 6px;
}

.gallery-card-inner {
  height: 200px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.gallery-card-thumb {
  position: relative;
  display: inline-block;
  line-height: 0;
}

/* Clips the blurred image so its faded edges are cropped instead of showing a
   hard cut-off at the tile border. */
.gallery-card-img-wrap {
  display: inline-block;
  max-width: 100%;
  overflow: hidden;
  border-radius: 6px;
  line-height: 0;
}

.gallery-card-img {
  display: block;
  max-width: 100%;
  max-height: 200px;
  object-fit: contain;
  border-radius: 6px;
  transition:
    filter 0.2s ease,
    transform 0.2s ease;
}

@media (prefers-reduced-motion: reduce) {
  .gallery-card-img {
    transition: none;
  }
}

/* `filter: blur()` fades toward transparent at the image edge; scaling the image
   up inside the clipped wrapper pushes those faded edges out of view so the blur
   fills the tile edge-to-edge. */
.gallery-card-img.thumb-blur {
  transform: scale(1.15);
}

.gallery-card:hover .gallery-card-img:not(.thumb-blur) {
  filter: brightness(1.2);
}

.gallery-card-badge {
  position: absolute;
  top: 4px;
  left: 4px;
  background: rgb(0 0 0 / 70%);
  color: rgb(255 255 255 / 92%);
  font-size: 0.7rem;
  padding: 3px 6px;
  border-radius: 3px;
  pointer-events: none;
}

/* ── Heart button ──────────────────────────────────────── */

/* The kit's small button, drawn 2rem square in the tile's corner and pressed over 44 px.
   Over the artwork it takes colors of its own: a chip dark in either scheme, its heart
   white (4.5:1 even over a white thumbnail), or the favorite's pink for a dark ground. */
.gallery-card-heart {
  --kit-button-fill: rgb(0 0 0 / 65%);
  --kit-button-hover: rgb(0 0 0 / 80%);
  --kit-button-edge: transparent;

  position: absolute;
  top: -2px;
  right: -2px;
  color: rgb(255 255 255 / 85%);
  opacity: 0;
  transition:
    opacity 0.15s,
    transform 0.15s;
}

.gallery-card-heart:focus-visible,
.gallery-card:hover .gallery-card-heart,
.gallery-card-heart[aria-pressed='true'] {
  opacity: 1;
}

.gallery-card-heart[aria-pressed='true'],
.gallery-card-heart:hover {
  color: var(--fav-on-scrim);
}

.gallery-card-heart:hover {
  transform: scale(1.1);
}

.gallery-card-heart:active {
  transform: scale(0.95);
}

/* The heart still shows and changes color, without fading or growing. */
@media (prefers-reduced-motion: reduce) {
  .gallery-card-heart {
    transition: none;
  }

  .gallery-card-heart:hover,
  .gallery-card-heart:active {
    transform: none;
  }
}
</style>
