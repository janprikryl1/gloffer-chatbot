import type { FC } from "react"
import permissionsImage from "@/assets/antigravity/mcp-permissions.webp"
import { CodeBlock } from "@/components/CodeBlock.tsx"
import { Screenshot, Step, StepText } from "@/components/agents/Steps.tsx"

export const AntigravitySteps: FC<{ config: string }> = ({ config }) => (
  <ol className="space-y-6">
    <Step number={1} title="Najděte konfigurační soubor">
      <StepText>
        V postranním panelu otevřete Customizations → Installed a sjeďte na MCP
        Servers. Tlačítko Copy Config File Path v záhlaví zkopíruje cestu k
        souboru <code>mcp_config.json</code>. Obvykle je to{" "}
        <code>~/.gemini/config/mcp_config.json</code>.
      </StepText>
    </Step>
    <Step number={2} title="Přidejte server">
      <StepText>
        Otevřete soubor v textovém editoru, vložte tuto konfiguraci a uložte ho.
        Pokud v něm už nějaké servery máte, přidejte jen část{" "}
        <code>gloffer</code>. Soubor s heslem neukládejte do gitu.
      </StepText>
      <CodeBlock code={config} lang="json" title="mcp_config.json" />
    </Step>
    <Step number={3} title="Restartujte Antigravity">
      <StepText>
        Po novém spuštění má být server v Customizations → Installed → MCP
        Servers se zelenou tečkou.
      </StepText>
    </Step>
    <Step number={4} title="Povolte nástroje bez potvrzování (volitelné)">
      <StepText>
        Antigravity se před voláním nástroje ptá. Když to nechcete, otevřete
        Settings → General → Tool permissions → MCP tools, klikněte na Add,
        nechte Allow a zadejte server <code>gloffer</code>. S předvolbou Turbo
        to není potřeba.
      </StepText>
      <Screenshot
        src={permissionsImage}
        alt="Nastavení MCP Tools v Antigravity se zvýrazněným tlačítkem Add"
        width={810}
        height={260}
      />
    </Step>
    <Step number={5} title="Začněte psát">
      <StepText>
        Napište, co hledáte, například „Najdi mi na Glofferu dárek pro
        kamarádku“. Agent si nástroje katalogu najde sám.
      </StepText>
    </Step>
  </ol>
)
