import { useEffect, useState, type FC } from "react"
import { CopyButton } from "@/components/CopyButton.tsx"
import { highlight, type CodeLanguage } from "@/lib/highlight.ts"
import { cn } from "@/lib/utils.ts"

type Props = {
  code: string
  lang?: CodeLanguage
  title?: string
  className?: string
  maxHeight?: string
}

export const CodeBlock: FC<Props> = ({
  code,
  lang = "text",
  title,
  className,
  maxHeight = "32rem",
}) => {
  const [html, setHtml] = useState<string | null>(null)

  useEffect(() => {
    let cancelled = false
    setHtml(null)
    highlight(code, lang)
      .then((result) => {
        if (!cancelled) setHtml(result)
      })
      .catch(() => {
        if (!cancelled) setHtml(null)
      })
    return () => {
      cancelled = true
    }
  }, [code, lang])

  return (
    <div
      className={cn(
        "group relative overflow-hidden rounded-lg border bg-muted/40 text-[13px]",
        className
      )}
    >
      {title && (
        <div className="flex items-center justify-between border-b bg-muted/60 px-3 py-1 font-mono text-xs text-muted-foreground">
          <span className="truncate">{title}</span>
          <CopyButton value={code} />
        </div>
      )}
      {!title && (
        <CopyButton
          value={code}
          className="absolute top-1.5 right-1.5 z-10 bg-background/80 opacity-0 group-hover:opacity-100 focus-visible:opacity-100"
        />
      )}
      <div className="overflow-auto" style={{ maxHeight }}>
        {html ? (
          <div
            className="shiki-block [&_pre]:min-w-fit [&_pre]:bg-transparent! [&_pre]:p-3 [&_pre]:leading-relaxed"
            // biome-ignore lint/security/noDangerouslySetInnerHtml: shiki output is escaped
            dangerouslySetInnerHTML={{ __html: html }}
          />
        ) : (
          <pre className="p-3 leading-relaxed whitespace-pre">{code}</pre>
        )}
      </div>
    </div>
  )
}

export const JsonBlock: FC<{
  value: unknown
  title?: string
  maxHeight?: string
  className?: string
}> = ({ value, title, maxHeight, className }) => (
  <CodeBlock
    code={JSON.stringify(value, null, 2) ?? "null"}
    lang="json"
    title={title}
    maxHeight={maxHeight}
    className={className}
  />
)
