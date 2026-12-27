# DomainMail (`v1.0.0`)

> Extensão oficial **Estável** para o ecossistema **[Domain-System OS](https://github.com/hadelrachid/domain-system)**.

Central global de comunicação **SMTP Autenticado** para todo o DomainSystem (DomainDrop, DomainCommerce, Auth e Disputas), com senha criptografada via **AES-256-GCM**, presets de 1 clique (Hostinger, Gmail, Brevo, Resend), teste ao vivo com diagnóstico SMTP e histórico global de envios.

## ✨ Recursos (`v1.0.0`)
- **Painel `/admin/mail`:** configuração centralizada de Host, Porta (`465` SSL / `587` STARTTLS), Usuário, Senha criptografada (`enc:v1:...` via `APP_KEY`) e Remetente (`From Name` / `From Address`).
- **Presets em 1 clique:** Hostinger (`smtp.hostinger.com:465`), Gmail, Brevo e Resend.
- **Teste SMTP ao vivo (`POST /admin/mail/test`):** envia um e-mail real e exibe imediatamente sucesso ou o código/mensagem exata de erro do servidor SMTP.
- **Monitor Global de Envios:** registra automaticamente os últimos 100 disparos do `core.mailer` em todo o sistema.

## 📄 Licença
MIT.
