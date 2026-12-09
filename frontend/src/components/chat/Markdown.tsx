import type { FC } from "react"
import ReactMarkdown, { type Components } from "react-markdown"
import remarkGfm from "remark-gfm"
import { safeUrl } from "@/lib/format.ts"

const components: Components = {
  a: ({ href, children }) => {
    const url = safeUrl(href)
    if (!url) return <span>{children}</span>
    return (
      <a href={url} target="_blank" rel="noopener noreferrer nofollow">
        {children}
      </a>
    )
  },
  // Images from model output would load third-party URLs; show them as links instead.
  img: ({ src, alt }) => {
    const url = safeUrl(typeof src === "string" ? src : null)
    return url ? (
      <a href={url} target="_blank" rel="noopener noreferrer nofollow">
        {alt || "obrázek"}
      </a>
    ) : null
  },
}

export const Markdown: FC<{ children: string }> = ({ children }) => (
  <div className="markdown">
    <ReactMarkdown
      remarkPlugins={[remarkGfm]}
      skipHtml
      urlTransform={(url) => safeUrl(url) ?? ""}
      components={components}
    >
      {children}
    </ReactMarkdown>
  </div>
)
