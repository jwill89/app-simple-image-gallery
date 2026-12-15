import { describe, expect, it } from 'vitest'
import { UPLOAD_LIMITS, planUploadBatches } from '../constants/uploads'

const MB = 1024 * 1024
const files = (...sizes: number[]) => sizes.map((size, at) => ({ size, at }))
const range = (from: number, to: number) => Array.from({ length: to - from }, (_, i) => from + i)

/** Each request's files, by their place in the list. */
const plan = (
  ...[list, limits]: Parameters<typeof planUploadBatches<{ size: number; at: number }>>
) => planUploadBatches(list, limits).map((batch) => batch.map(({ at }) => at))

describe('planUploadBatches', () => {
  it('sends at most 20 files a request, in order', () => {
    expect(plan(files(...Array<number>(28).fill(MB)))).toEqual([range(0, 20), range(20, 28)])
  })

  it('sends exactly 20 in one request, and the 21st in another', () => {
    expect(plan(files(...Array<number>(20).fill(MB)))).toEqual([range(0, 20)])
    expect(plan(files(...Array<number>(21).fill(MB)))).toEqual([range(0, 20), [20]])
  })

  it('starts a new request before the bytes would pass the request limit', () => {
    expect(plan(files(60 * MB, 50 * MB, 40 * MB, 10 * MB, 1 * MB))).toEqual([[0], [1, 2, 3], [4]])
  })

  it('sends a file at the size limit on its own', () => {
    expect(plan(files(MB, UPLOAD_LIMITS.bytesPerFile, MB))).toEqual([[0], [1], [2]])
    expect(plan(files(UPLOAD_LIMITS.bytesPerFile))).toEqual([[0]])
  })

  it('plans nothing for no files', () => {
    expect(plan([])).toEqual([])
  })

  it('takes other limits', () => {
    expect(plan(files(5, 5, 5), { filesPerRequest: 2, bytesPerRequest: 12 })).toEqual([[0, 1], [2]])
  })
})
