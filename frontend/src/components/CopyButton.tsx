import { useState, type FC } from "react"
import { Check, Copy } from "lucide-react"
import { toast } from "sonner"
import { Button } from "@/components/ui/button.tsx"
import { cn } from "@/lib/utils.ts"

type Props = {
  value: string
  label?: string
  className?: string
}

export const CopyButton: FC<Props> = ({ value, label, className }) => {
  const [copied, setCopied] = useState(false)

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(value)
      setCopied(true)
      window.setTimeout(() => setCopied(false), 1500)
    } catch {
      toast.error("Kopírování se nepodařilo, zkopírujte text ručně.")
    }
  }

  return (
    <Button
      type="button"
      variant="ghost"
      size={label ? "sm" : "icon-sm"}
      onClick={copy}
      className={cn("shrink-0", className)}
      aria-label={label ?? "Kopírovat"}
      title="Kopírovat"
    >
      {copied ? <Check className="text-emerald-600" /> : <Copy />}
      {label}
    </Button>
  )
}
