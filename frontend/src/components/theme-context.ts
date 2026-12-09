import { createContext } from "react"

export type Theme = "dark" | "light" | "system"

export type ThemeProviderState = {
  theme: Theme
  setTheme: (theme: Theme) => void
}

// Kept apart from theme-provider.tsx so that file exports only a component and Fast Refresh keeps state.
export const ThemeProviderContext = createContext<
  ThemeProviderState | undefined
>(undefined)
