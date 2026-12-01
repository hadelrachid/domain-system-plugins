# DomainDrop (`v2.10.21`)

> Extensão oficial **Estável e Homologada** para o ecossistema **[Domain-System OS](https://github.com/hadelrachid/domain-system)**.

Motor autônomo de dropshipping com arquitetura **SOLID**, integrado à API oficial do AliExpress (App ISV / OAuth2), precificação inteligente, variações elétricas e de grade, abas interativas em Markdown e interface administrativa reativa.

---

## ✨ Principais Recursos (`v2.10.21`)

- **Arquitetura SOLID & Linha de Montagem (`ProductAssemblyLine`):**
  - Mineração e normalização de catálogo estruturadas em estações especializadas (`CandidateNormalizationStation`, `CatalogPackagingStation`, `LinkProductScraperService`).
  - Controladores administrativos decompostos por Responsabilidade Única (SRP): `DropshipOAuthAdminController`, `DropshipMediaAdminController` e `DropshipOrderAdminController`, orquestrados via Façade em `DropshipAdminController`.
- **Integração Oficial AliExpress (OAuth2 + App ISV):**
  - Autenticação OAuth2 com validação HMAC de `state`, renovação de tokens, consulta de estoque/SKUs em tempo real e verificação estrita de certificados SSL (`CURLOPT_SSL_VERIFYPEER => true`).
- **Variações Avançadas & Experiência de Compra:**
  - Suporte completo a **Tensão Elétrica / Voltagem** (`127V`, `220V`, `Bivolt`, etc.), além de Tamanhos (`P`, `M`, `G`, `GG`) e Cores.
  - **Título e Subtítulo Editáveis para SEO & Google Ads** sem quebrar a integridade do checkout ou o mapeamento de SKUs do fornecedor.
  - **Observações de Compra** exibidas em destaque antes do checkout (ex.: limite de unidades por comprador).
  - **Descrição Adicional em Markdown & Abas Oficiais Estilo AliExpress:** Suporte a tabelas de especificações técnicas, itens inclusos e guias interativas (*Avaliações*, *Detalhes*, *Informações Gerais*, *Loja* e *Você também vai gostar*).
- **UX Moderna & Performance:**
  - Sistema unificado de notificações **`MessageToast`** com diálogos de confirmação assíncronos em glassmorphism (`MessageToast.confirm()`), eliminando 100% dos `alert()` e `confirm()` nativos do navegador.
  - Salvamento instantâneo de preços e margens via **AJAX (`JsonResponse`)** sem recarregar a página.

---

## 📌 Requisitos

- **Domain-System OS (CockPit)** versão 2.9 ou superior.
- **PHP 8.2+** com extensões nativas `pdo`, `curl`, `json` e `zip` habilitadas (arquitetura zero dependências externas).
- **DomainCommerce (`v2.8.8+`)** para liquidação financeira via Pix, Cartão, PayPal e Stripe.

---

## 🚀 Como Instalar no Domain-System (CockPit)

1. Baixe o pacote compactado `domain_drop.zip` na seção de [Releases](https://github.com/hadelrachid/domain-system-plugins/releases/latest) do Hub Oficial ou deste repositório.
2. Acesse o painel administrativo do seu site Domain-System (`/admin`).
3. No menu lateral, vá até a seção **Módulos (Plugins)**.
4. Clique no botão **Adicionar Novo** localizado no topo da página.
5. Selecione o arquivo `domain_drop.zip` e clique em **Instalar Agora**.
6. O sistema validará a integridade criptográfica (SHA-256), descompactará os arquivos em `src/Plugins/domain_drop`, executará as migrações e ativará o módulo imediatamente.

---

## ⚙️ Atualizações Automáticas

Quando uma nova versão estável é publicada, o painel do Domain-System notifica automaticamente e oferece atualização atômica com verificação SHA-256 em 1 clique.

---

## 📄 Licença

Este projeto é distribuído sob a licença **MIT**. Consulte o arquivo [LICENSE](LICENSE) para mais informações.
