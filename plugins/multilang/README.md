# DomainMultiLang (`multilang`) 🌐

> Plugin oficial **Multi-Idioma (`PT-BR / ES-ES / EN-US`)** e **Multi-Moeda (`BRL / EUR / USD / GBP`)** para o **[Domain-System OS](https://github.com/hadelrachid/domain-system)**.

## Recursos (`v1.0.0`)
- **Arquitetura Ring 3 (SOLID):** zero acoplamento rígido; expõe o link oficial `core.i18n` (`MultilangManagerInterface`) e o filtro `theme.layout.data` (`$layoutData['i18n']`).
- **Presets 1-Clique no Painel (`/admin/multilang`):**
  - 🇧🇷 **Brasil (`pt-BR` / `BRL` / `R$ 1.250,00`)**
  - 🇪🇸 **Espanha / Europa (`es-ES` / `EUR` / `1.250,00 €`)**
  - 🇺🇸 **Estados Unidos (`en-US` / `USD` / `$1,250.00`)**
  - 🌐 **Global Automático** (detecção zero-latência via Cookie → `CF-IPCountry` / GeoIP → `Accept-Language` → fallback)
- **Formatação e Conversão Monetária Nativa:** vírgula/ponto decimal e posição de símbolo conforme padrão real de cada moeda (`BRL`, `EUR`, `USD`, `GBP`).
- **Tradução em 2 Camadas:**
  1. Dicionários locais instantâneos (`lang/pt-BR.php`, `lang/es-ES.php`, `lang/en-US.php`) extensíveis via hook `multilang.translations.register` (OCP).
  2. Cache em banco (`multilang_content_translations`, SQLite + MySQL) para produtos, artigos de blog, cursos e páginas.
- **Segurança:** proteção CSRF em todas as rotas administrativas e validação anti-Open-Redirect em `/i18n/switch`.

## Instalação
Instale em 1 clique pelo **Marketplace de Plugins** do Domain-System (Hub `hadelrachid/domain-system-plugins`) ou extraia o pacote da Release oficial em `src/Plugins/multilang`.

## Licença
Distribuído sob a licença **MIT**. Veja [LICENSE](LICENSE).
