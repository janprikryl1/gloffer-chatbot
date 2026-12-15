import type { FC, ReactNode } from "react"

type ScreenshotProps = {
  src: string
  alt: string
  width: number
  height: number
}

export const Screenshot: FC<ScreenshotProps> = ({
  src,
  alt,
  width,
  height,
}) => (
  <img
    src={src}
    alt={alt}
    width={width}
    height={height}
    loading="lazy"
    className="h-auto max-w-full rounded-lg border"
  />
)

export const Step: FC<{
  number: number
  title: string
  children: ReactNode
}> = ({ number, title, children }) => (
  <li className="flex gap-3">
    <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-medium text-primary">
      {number}
    </span>
    <div className="min-w-0 flex-1 space-y-2">
      <h3 className="text-sm leading-6 font-medium">{title}</h3>
      {children}
    </div>
  </li>
)

export const StepText: FC<{ children: ReactNode }> = ({ children }) => (
  <p className="text-sm text-muted-foreground">{children}</p>
)
