# Store Customizer (`store_customizer` `v1.0.2`)

Plugin Ring 3 de **Identidade Visual White-Label** para o **DomainSystem + FlexTheme + DomainDrop**.

## Recursos
- **Zero código / Zero hardcode:** configure Nome da Loja, Slogan, Logotipo, Favicon, Cartão Social (`og:image`), Cores Primária e Destaque, Modo Claro ou Escuro, Barra de Aviso, Hero, Links Extras no Menu, E-mail, WhatsApp, Redes Sociais, Google Tag (`GTM-*` / `G-*`) e Rodapé direto no CockPit (`/admin/store-customizer`).
- **Arquitetura SOLID:**
  - `StoreBrandConfigDto` (DTO imutável com sanitização de cores hex, URLs e GTM).
  - `StoreBrandRepositoryInterface` + `AtomicJsonStoreBrandRepository` (gravação atômica em `config/plugins/store_customizer.json`).
  - `StoreBrandContextProviderInterface` + `StoreBrandContextProvider` (injeção automática nos hooks `theme.layout.data` e `theme.home.data`).
- **Compatível com `dropstore_theme`** (e qualquer tema FlexTheme que leia `$layoutData['brand']` / `$homeData['brand']`).
