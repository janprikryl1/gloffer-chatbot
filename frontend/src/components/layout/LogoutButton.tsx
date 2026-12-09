import type { FC } from "react"
import { useQuery, useQueryClient } from "@tanstack/react-query"
import { LogOut } from "lucide-react"
import { toast } from "sonner"
import { Button } from "@/components/ui/button.tsx"
import { api, setAuthenticated } from "@/lib/api.ts"

export const LogoutButton: FC = () => {
  const queryClient = useQueryClient()
  const { data } = useQuery({ queryKey: ["auth"], queryFn: api.auth })
  if (!data?.required) return null

  const logout = async () => {
    try {
      await api.logout()
    } catch {
      toast.error("Odhlášení se nepodařilo.")
      return
    }
    setAuthenticated(queryClient, false)
  }

  return (
    <Button
      variant="ghost"
      size="icon"
      onClick={logout}
      aria-label="Odhlásit"
      title="Odhlásit"
    >
      <LogOut />
    </Button>
  )
}
