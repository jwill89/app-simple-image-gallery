import { reactive, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { LocationQuery } from 'vue-router'
import type { KitSort } from '@jwill89/shared-components-vue'
import { positiveNumber } from '../router/query'

interface ListAddress {
  search: string
  sort: KitSort | null
  page: number
  pageSize: number
}

interface ListOptions {
  /** The columns the list may be sorted by. */
  sortable: readonly string[]
  /** The order it opens in. */
  sort: KitSort
  pageSizes: readonly number[]
  /** The rows on a page it opens with. */
  pageSize: number
}

/**
 * A list's search, order and page, kept in the address (`?search=cat&sort=-mediaCount&page=2`)
 * so a link or the Back button opens the list as it was. What the list opens with anyway is left
 * out of it.
 */
export function useListAddress(options: ListOptions): ListAddress {
  const route = useRoute()
  const router = useRouter()
  const page = route.name

  function read(query: LocationQuery): ListAddress {
    const sort = typeof query.sort === 'string' ? query.sort : ''
    const key = sort.replace(/^-/, '')
    const size = positiveNumber(query.size)
    return {
      search: typeof query.search === 'string' ? query.search : '',
      sort: options.sortable.includes(key)
        ? { key, direction: sort.startsWith('-') ? 'descending' : 'ascending' }
        : options.sort,
      page: positiveNumber(query.page) ?? 1,
      pageSize: size !== undefined && options.pageSizes.includes(size) ? size : options.pageSize,
    }
  }

  function write({ search, sort, page: at, pageSize }: ListAddress): LocationQuery {
    const order = sort ?? options.sort
    const isOpening = order.key === options.sort.key && order.direction === options.sort.direction
    return {
      ...(search === '' ? {} : { search }),
      ...(isOpening ? {} : { sort: `${order.direction === 'descending' ? '-' : ''}${order.key}` }),
      ...(at === 1 ? {} : { page: String(at) }),
      ...(pageSize === options.pageSize ? {} : { size: String(pageSize) }),
    }
  }

  const list = reactive(read(route.query))

  // An address this list writes is told from one a link or the Back button brings, which the
  // list follows: what was typed since the write began would otherwise be put back.
  let writing = 0
  watch(list, async () => {
    writing++
    await router.replace({ query: write(list) })
    writing--
  })
  watch(
    () => route.query,
    (query) => {
      if (writing === 0 && route.name === page) {
        Object.assign(list, read(query))
      }
    },
    { flush: 'sync' },
  )

  return list
}
