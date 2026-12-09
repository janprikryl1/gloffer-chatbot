import type { LucideIcon } from "lucide-react"
import {
  Bot,
  Code2,
  History,
  MessagesSquare,
  Settings,
  Wrench,
} from "lucide-react"

export type NavItem = {
  path: string
  label: string
  icon: LucideIcon
}

export const navigation: NavItem[] = [
  { path: "/", label: "Úvod a chat", icon: MessagesSquare },
  { path: "/nastroje", label: "Nástroje", icon: Wrench },
  { path: "/historie", label: "Historie", icon: History },
  { path: "/nastaveni", label: "Nastavení", icon: Settings },
  { path: "/pro-agenty", label: "Pro AI agenty", icon: Bot },
  { path: "/pro-vyvojare", label: "Pro vývojáře", icon: Code2 },
]
