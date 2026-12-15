/**
 * How the upload page fits files into requests the server takes whole.
 *
 * PHP applies these limits before the app sees a request, and quietly: past
 * max_file_uploads it drops the extra files, and past post_max_size it drops
 * the whole body. So a large selection goes in several requests, each within
 * every limit. They mirror the server's settings; keep them in sync with
 * backend/public/.user.ini (and its mod_php copy in .htaccess) and the
 * droplet's php.ini.
 */
interface UploadLimits {
  /** max_file_uploads: PHP's default of 20, which the droplet's php.ini keeps. */
  filesPerRequest: number
  /** upload_max_filesize 100M (backend/public/.user.ini). */
  bytesPerFile: number
  /** post_max_size 105M, less room for the multipart encoding around each file. */
  bytesPerRequest: number
}

export const UPLOAD_LIMITS: UploadLimits = {
  filesPerRequest: 20,
  bytesPerFile: 100 * 1024 * 1024,
  bytesPerRequest: 100 * 1024 * 1024,
}

/**
 * Splits files, in order, into requests within the limits. Each is within
 * bytesPerFile: the page turns a larger one down as it is chosen.
 */
export function planUploadBatches<T extends { size: number }>(
  files: readonly T[],
  limits: Pick<UploadLimits, 'filesPerRequest' | 'bytesPerRequest'> = UPLOAD_LIMITS,
): T[][] {
  const batches: T[][] = []
  let batch: T[] = []
  let bytes = 0

  for (const file of files) {
    const full =
      batch.length === limits.filesPerRequest || bytes + file.size > limits.bytesPerRequest
    if (full || batches.length === 0) {
      batch = []
      bytes = 0
      batches.push(batch)
    }
    batch.push(file)
    bytes += file.size
  }

  return batches
}
