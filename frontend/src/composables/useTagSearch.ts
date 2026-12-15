import { computed, nextTick, onScopeDispose, ref } from 'vue'
import { useGalleryStore, type Tag } from '../stores/gallery'

/** Matches offered at once; more come from typing more. */
const MATCHES = 20
/** Wait this long after a keystroke before asking the server. */
const SEARCH_DELAY_MS = 150

/**
 * The tags a KitCombobox offers: the server's best matches for what is typed (exact,
 * then prefix, then containing), without the ones `leaveOut` names. The gallery has
 * thousands of tags, so a picker searches rather than filtering a list of them all.
 */
export function useTagSearch(leaveOut: () => readonly number[]) {
  const store = useGalleryStore()
  const found = ref<Tag[]>([])
  const searching = ref(false)
  const failed = ref(false)
  let latest = 0
  let asked = ''
  let timer: ReturnType<typeof setTimeout> | undefined

  /** Searches now, as when a box is first focused. */
  async function searchNow(text: string) {
    clearTimeout(timer)
    asked = text
    // Only the latest search's answer counts; an earlier one may arrive later.
    const turn = ++latest
    searching.value = true
    let matches: Tag[] = []
    let refused = false
    try {
      matches = await store.searchTags(text.trim(), leaveOut(), MATCHES)
    } catch {
      refused = true
    }
    if (turn !== latest) {
      return
    }
    // The list highlights its first option, which Enter picks, as it goes from empty to
    // not, but not as one answer replaces another, so it is emptied in between.
    found.value = []
    await nextTick()
    found.value = matches
    failed.value = refused
    searching.value = false
  }

  /** Searches once the typing pauses. The box also says what it starts with, which nobody typed. */
  function search(text: string) {
    if (text === asked) {
      return
    }
    asked = text
    clearTimeout(timer)
    timer = setTimeout(() => void searchNow(text), SEARCH_DELAY_MS)
  }

  onScopeDispose(() => {
    clearTimeout(timer)
  })

  return {
    tags: computed(() => found.value.filter((tag) => !leaveOut().includes(tag.tagId))),
    /** Whether the list has nothing to show yet, rather than nothing to offer. */
    waiting: computed(() => searching.value && found.value.length === 0),
    emptyText: computed(() =>
      failed.value ? "Couldn't search the tags. Type again to retry." : 'No matching tags',
    ),
    search,
    searchNow,
  }
}
