import type { FC, ReactNode } from "react"
import chatImage from "@/assets/claude-desktop/chat.webp"
import editConfigImage from "@/assets/claude-desktop/edit-config.webp"
import menuSettingsImage from "@/assets/claude-desktop/menu-settings.webp"
import settingsExtensionsImage from "@/assets/claude-desktop/settings-extensions.webp"
import { CodeBlock } from "@/components/CodeBlock.tsx"

type ScreenshotProps = {
  src: string
  alt: string
  width: number
  height: number
}

const Screenshot: FC<ScreenshotProps> = ({ src, alt, width, height }) => (
  <img
    src={src}
    alt={alt}
    width={width}
    height={height}
    loading="lazy"
    className="h-auto max-w-full rounded-lg border"
  />
)

const Step: FC<{ number: number; title: string; children: ReactNode }> = ({
  number,
  title,
  children,
}) => (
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

const StepText: FC<{ children: ReactNode }> = ({ children }) => (
  <p className="text-sm text-muted-foreground">{children}</p>
)

export const ClaudeDesktopSteps: FC<{ config: string }> = ({ config }) => (
  <ol className="space-y-6">
    <Step number={1} title="Otevřete nastavení">
      <StepText>
        V Claude Desktop klikněte vlevo dole na své jméno a vyberte Settings.
      </StepText>
      <Screenshot
        src={menuSettingsImage}
        alt="Nabídka účtu v Claude Desktop se zvýrazněnou položkou Settings"
        width={336}
        height={376}
      />
    </Step>
    <Step number={2} title="Přejděte na rozšíření">
      <StepText>
        Vlevo vyberte Desktop app, sjeďte dolů a u položky Extensions klikněte
        na Manage.
      </StepText>
      <Screenshot
        src={settingsExtensionsImage}
        alt="Nastavení Desktop app se zvýrazněným tlačítkem Manage u Extensions"
        width={1250}
        height={316}
      />
    </Step>
    <Step number={3} title="Otevřete konfiguraci">
      <StepText>
        V části Local MCP servers klikněte na Edit config. Otevře se složka se
        souborem <code>claude_desktop_config.json</code>, který otevřete v
        textovém editoru.
      </StepText>
      <Screenshot
        src={editConfigImage}
        alt="Stránka Extensions se zvýrazněným tlačítkem Edit config"
        width={710}
        height={552}
      />
    </Step>
    <Step number={4} title="Přidejte server">
      <StepText>
        Vložte do souboru tuto konfiguraci a uložte ho. Pokud v něm už něco
        máte, přidejte jen část <code>mcpServers</code> a zbytek nechte. Na
        počítači musí být nainstalovaný Node.js, server se připojuje přes
        nástroj <code>mcp-remote</code>.
      </StepText>
      <CodeBlock code={config} lang="json" title="claude_desktop_config.json" />
    </Step>
    <Step number={5} title="Restartujte Claude Desktop">
      <StepText>
        Aplikaci úplně ukončete a znovu spusťte. Zavřít okno nestačí, na Windows
        ji ukončete přes ikonu vedle hodin.
      </StepText>
    </Step>
    <Step number={6} title="Začněte psát">
      <StepText>
        Napište, co hledáte. Claude si nástroje katalogu najde a použije sám.
      </StepText>
      <Screenshot
        src={chatImage}
        alt="Chat s dotazem na dárek pro kamarádku, Claude použil nástroje Gloffer"
        width={950}
        height={205}
      />
    </Step>
  </ol>
)
