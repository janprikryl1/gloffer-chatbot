import { lazy, Suspense, type FC } from "react"
import { BrowserRouter, Route, Routes } from "react-router"
import { QueryClient, QueryClientProvider } from "@tanstack/react-query"
import { Skeleton } from "@/components/ui/skeleton.tsx"
import { Toaster } from "@/components/ui/sonner.tsx"
import { TooltipProvider } from "@/components/ui/tooltip.tsx"
import { AuthGate } from "@/components/auth/AuthGate.tsx"
import { AppLayout } from "@/components/layout/AppLayout.tsx"
import { HomePage } from "@/pages/HomePage.tsx"
import { NotFoundPage } from "@/pages/NotFoundPage.tsx"

const ToolsPage = lazy(() => import("@/pages/ToolsPage.tsx"))
const HistoryPage = lazy(() => import("@/pages/HistoryPage.tsx"))
const SettingsPage = lazy(() => import("@/pages/SettingsPage.tsx"))
const ForAgentsPage = lazy(() => import("@/pages/ForAgentsPage.tsx"))
const ForDevelopersPage = lazy(() => import("@/pages/ForDevelopersPage.tsx"))

const queryClient = new QueryClient({
  defaultOptions: {
    queries: { retry: 1, refetchOnWindowFocus: false, staleTime: 30_000 },
  },
})

const PageFallback: FC = () => (
  <div className="mx-auto max-w-6xl space-y-4">
    <Skeleton className="h-8 w-64" />
    <Skeleton className="h-96" />
  </div>
)

const page = (Component: FC) => (
  <Suspense fallback={<PageFallback />}>
    <Component />
  </Suspense>
)

const App: FC = () => (
  <QueryClientProvider client={queryClient}>
    <TooltipProvider>
      <AuthGate>
        <BrowserRouter>
          <Routes>
            <Route element={<AppLayout />}>
              <Route index element={<HomePage />} />
              <Route path="nastroje" element={page(ToolsPage)} />
              <Route path="historie" element={page(HistoryPage)} />
              <Route path="nastaveni" element={page(SettingsPage)} />
              <Route path="pro-agenty" element={page(ForAgentsPage)} />
              <Route path="pro-vyvojare" element={page(ForDevelopersPage)} />
              <Route path="*" element={<NotFoundPage />} />
            </Route>
          </Routes>
        </BrowserRouter>
      </AuthGate>
      <Toaster richColors position="top-right" />
    </TooltipProvider>
  </QueryClientProvider>
)

export default App
