import { useEffect, type FC, type ReactNode } from "react"
import { useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2 } from "lucide-react"
import { LoginPage } from "@/components/auth/LoginPage.tsx"
import { Notice } from "@/components/Notice.tsx"
import { AUTH_REQUIRED_EVENT, api } from "@/lib/api.ts"

export const AuthGate: FC<{ children: ReactNode }> = ({ children }) => {
  const queryClient = useQueryClient()
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["auth"],
    queryFn: api.auth,
    staleTime: Number.POSITIVE_INFINITY,
    retry: 2,
  })

  useEffect(() => {
    const onAuthRequired = () => {
      void queryClient.invalidateQueries({ queryKey: ["auth"] })
    }
    window.addEventListener(AUTH_REQUIRED_EVENT, onAuthRequired)
    return () => window.removeEventListener(AUTH_REQUIRED_EVENT, onAuthRequired)
  }, [queryClient])

  if (isLoading) {
    return (
      <div className="flex min-h-screen items-center justify-center">
        <Loader2 className="size-6 animate-spin text-muted-foreground" />
      </div>
    )
  }
  if (isError) {
    return (
      <div className="mx-auto max-w-md p-6 pt-24">
        <Notice tone="error">Backend neodpovídá: {error.message}</Notice>
      </div>
    )
  }
  if (data?.required && !data.authenticated) {
    return <LoginPage />
  }
  return children
}
