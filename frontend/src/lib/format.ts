import { format, formatDistanceToNow } from "date-fns"
import { cs } from "date-fns/locale"

const numberFormat = new Intl.NumberFormat("cs-CZ")

export const formatNumber = (value: number | null | undefined) =>
  value === null || value === undefined ? "–" : numberFormat.format(value)

export const formatCost = (value: number | null | undefined) => {
  if (value === null || value === undefined) return "–"
  if (value === 0) return "$0"
  if (value < 0.01) return `$${value.toFixed(4)}`
  return `$${value.toFixed(value < 1 ? 3 : 2)}`
}

export const formatMs = (value: number | null | undefined) => {
  if (value === null || value === undefined) return "–"
  return value < 1000 ? `${value} ms` : `${(value / 1000).toFixed(1)} s`
}

export const formatDateTime = (iso: string) =>
  format(new Date(iso), "d. M. yyyy HH:mm:ss")

export const formatRelative = (iso: string) =>
  formatDistanceToNow(new Date(iso), { addSuffix: true, locale: cs })

export const formatPercent = (value: number) =>
  `${(value * 100).toLocaleString("cs-CZ", { maximumFractionDigits: 1 })} %`

/** Only http(s) links reach the DOM; model output must not inject javascript: URLs. */
export const safeUrl = (url: string | null | undefined): string | null => {
  if (!url) return null
  try {
    const parsed = new URL(url, window.location.origin)
    return parsed.protocol === "http:" || parsed.protocol === "https:"
      ? parsed.href
      : null
  } catch {
    return null
  }
}
