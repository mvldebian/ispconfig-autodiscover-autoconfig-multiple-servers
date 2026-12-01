# ispconfig-autodiscover-autoconfig-multiple-servers

Solução de autodiscover e autconfig centralizada para consultar multiplos servidores ISPConfig e fornecer a configuração correta para os clientes de e-mail baseado em qual servidor o dominio e conta estão hospedados.

<img width="1255" height="939" alt="image" src="https://github.com/user-attachments/assets/7891ccb7-ce7b-46d1-8b2b-0df0d797155e" />


<img width="875" height="709" alt="image" src="https://github.com/user-attachments/assets/e3651099-0f1a-4a66-b516-01c60738cd61" />



# 🚀 Deploy do Serviço Centralizado Autoconfig

Este documento descreve a implantação de uma solução centralizada para configuração automática de e-mail (Autodiscover para Outlook e Autoconfig para Thunderbird) para um ambiente com **múltiplos servidores ISPConfig independentes**.

O sistema consulta todos os painéis em paralelo, descobre em qual deles o domínio do cliente está hospedado e retorna as configurações corretas de IMAP e SMTP.

## 📋 Arquitetura e Pré-requisitos

- **Servidor Web de Descoberta:** Servidor com Apache/Nginx, PHP 8.0+ (com extensões `curl`, `xml` e `imap`) e SSL válido (Let's Encrypt).
- **Painéis ISPConfig:** servidores ISPConfig independentes (ex: `painelvip1` a `painelvip6`, etc).
- **SMTP:** Utiliza a porta **587 (STARTTLS)**.
- **IMAP:** Utiliza a porta **993 (SSL)**.

---

## 1. Configuração nos Painéis ISPConfig

Para cada um dos 6 painéis, faça o seguinte:

1. Acesse o ISPConfig como `admin`.
2. Vá em **Sistema → Usuários Remotos** e crie um usuário chamado `autodiscover_ro`.
3. Defina uma senha forte (será usada no arquivo `lookup.php`).
4. Em **Permissões**, marque **apenas**:
   - ✅ **Mail domain functions** (para buscar o domínio).
   - ✅ **Server functions** (para buscar o hostname do servidor).
5. Marque para que o acesso remoto seja somente a partir do IP do **Servidor Web de Descoberta**.

---

## 2. Criação do Site no Servidor de Descoberta

No servidor web onde o serviço ficará hospedado:
1. Crie um site no ISPConfig chamado `autoconfig.provedor.com.br` (ou similar) com suporte a PHP e SSL.
2. Adicione `autodiscover` como alias para este mesmo site. Site config adicionar: ServerAlias autodiscover.*
3. Acesse a raiz do site via SSH (`/var/www/autoconfig.provedor.com.br/web`) e envie os arquivos para ela.

---

## 3. Código do Backend

Ajuste o arquivo `lib/lookup.php`. Este arquivo gerencia a autenticação via `session_id`, a busca paralela e o fallback correto para o hostname do próprio painel.
Aqui você define via array todos servidores ISPCOnfig onde você possue contas de email.



        [
            'name'  => 'ISPCONFIG1',
            'url'   => 'https://isp01.provedor.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL1',
            'fallback_mail_host' => 'isp01.provedor.com.br',
        ],
        [
            'name'  => 'ISPCONFIG2',
            'url'   => 'https://isp01.provedor.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL2',
            'fallback_mail_host' => 'isp01.provedor.com.br',
        ],

        
        ETC ...


## 4. DNS do serviço e em zona de clientes

Descreve os registros DNS necessários para o funcionamento do serviço centralizado de configuração automática de e-mail (Outlook e Thunderbird).

O ambiente é composto por um servidor central de descoberta e múltiplos painéis ISPConfig independentes.

Todos os domínios dos clientes devem apontar para o servidor central, que se encarrega de descobrir em qual painel a conta está hospedada.

---

## 1. Zona DNS do Domínio do Serviço (`provedor.com.br`)

Estes registros devem ser criados **uma única vez** na zona DNS do domínio que hospeda a infraestrutura (ex: `eth1.com.br`). Eles garantem que os clientes de e-mail consigam encontrar o servidor de descoberta.

| Tipo | Nome / Host | Valor / Destino | TTL | Obrigatório |
| :--- | :--- | :--- | :--- | :--- |
| **A** | `autoconfig.provedor.com.br` | `IP_DO_SERVIDOR_WEB` | 3600 | ✅ |
| **A** | `autodiscover.provedor.com.br` | `IP_DO_SERVIDOR_WEB` | 3600 | ✅ |

> **⚠️ Nota sobre SSL:** O servidor web apontado por esses registros deve possuir um certificado SSL válido (ex: Let's Encrypt) para ambos os hostnames. O Outlook e o Thunderbird rejeitam certificados autoassinados ou expirados.

---

## 2. Zona DNS dos Domínios dos Clientes (`cliente.com.br`)

Para **cada domínio de cliente** atendido pelos painéis, os seguintes registros devem ser criados na zona DNS desse cliente.

Substitua `cliente.com.br` pelo domínio real (ex: `3rba.com.br`) e `mail.cliente.com.br` pelo servidor de e-mail de entrada (MX) real do cliente.

| Tipo | Nome / Host | Valor / Destino | Prioridade | TTL | Obrigatório |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **CNAME** | `autoconfig.cliente.com.br` | `autoconfig.provedor.com.br` | - | 3600 | ✅ (Thunderbird) |
| **SRV** | `_autodiscover._tcp.cliente.com.br` | `0 0 443 autoconfig.provedor.com.br` | 0 | 3600 | ✅ (Outlook) |

### 🔍 Detalhamento dos Registros

*   **CNAME (`autoconfig`):** Redireciona as buscas do Thunderbird para o servidor central. O cliente acessará `https://autoconfig.cliente.com.br/mail/config-v1.1.xml`, que será resolvido para o servidor do provedor.
*   **SRV (`_autodiscover._tcp`):** Informa ao Outlook para onde enviar a requisição de descoberta. A estrutura do valor é `[Prioridade] [Peso] [Porta] [Destino]`. A porta deve ser obrigatoriamente `443` (HTTPS).

---

## 3. Configuração em Provedores Específicos

### Cloudflare
Se o DNS do cliente estiver na Cloudflare, **todos os registros de autoconfiguração devem ficar em modo "DNS only" (nuvem cinza)**.
*   Não ative o Proxy (nuvem laranja) no CNAME `autoconfig`. O proxy da Cloudflare quebra a verificação SSL do Outlook e do Thunderbird, fazendo com que a configuração falhe silenciosamente.

### Registro.br
O painel do Registro.br possui limitações para registros SRV em algumas versões antigas. Caso não seja possível criar o SRV diretamente, recomende ao cliente alterar os nameservers para um provedor de DNS (Cloudflare, Route 53, etc.) que suporte todos os tipos de registros.

## 4. Cache e Ratelimit

### Rate Limit
O sistema conta com proteção contra abusos de solicitações para as paginas de discover que consultam as APIS e para página de dianóstico.
Pode ser ajustado no arquivo `ratelimit.php`

### Cache
O diretório de cache deve ser padronizado conforme sua estrutura de diretórios nas páginas `lookup.php` e `ratelimit.php`
