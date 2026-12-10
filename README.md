# MedCore

Base de um sistema de clínica com API Laravel e interface React. Os painéis são iniciais: os módulos mostrados como “Em breve” ainda não estão implementados.

## Execução local

As dependências instaladas atualmente exigem PHP 8.4 ou superior, com extensões como `mbstring` habilitadas, além de Composer, Node.js e um banco configurado. No diretório `backend`, instale as dependências com `composer install`, copie `.env.example` para `.env` se necessário, configure o banco, execute `php artisan key:generate` para uma instalação nova e `php artisan migrate`. Inicie a API com `php artisan serve`.

No diretório `frontend`, execute `npm install` e `npm run dev`. A interface usa `http://127.0.0.1:8000/api` por padrão; configure `VITE_API_URL` no `.env` do frontend se a API estiver em outro endereço.

Os usuários precisam existir no banco e ter um dos perfis `admin`, `medico`, `recepcao` ou `financeiro`. Não utilize o `AdminSeeder` existente em produção: ele contém uma senha fixa de demonstração e precisa ser revisto antes de ser usado.

Após executar as migrações, crie o primeiro administrador com `php artisan medcore:admin`. O comando solicita nome, e-mail e senha sem exibir a senha e só funciona quando ainda não existe administrador. Depois entre no painel administrativo e acesse “Usuários e permissões”.

Somente administradores ativos podem acessar `GET /api/users`, `POST /api/users` e `PUT /api/users/{id}`. O cadastro exige nome, e-mail único, perfil e senha de pelo menos 12 caracteres. Na edição, a senha é opcional e `is_active` controla a ativação. Um administrador não pode alterar seu próprio perfil ou desativar a própria conta. A mudança de perfil, senha ou ativação revoga os tokens do usuário afetado. Usuários inativos não conseguem entrar nem utilizar a API. Erros de validação retornam 422; usuários sem permissão recebem 403.

## Contrato de acesso atual

O login (`POST /api/login`) retorna um token Sanctum; use-o como `Authorization: Bearer <token>` nas rotas autenticadas. `GET /api/me` identifica o usuário e `POST /api/logout` revoga o token atual. Requisições não autenticadas recebem 401.

Para `/api/patients`, administrador, médico e recepção podem consultar; administrador e recepção podem criar e editar; somente administrador pode excluir. Financeiro não tem acesso a esse recurso. Ações sem permissão retornam 403. Essas regras são uma primeira proposta e devem ser revisadas junto com o fluxo real da clínica.

O cadastro de pacientes exige nome e CPF válido e único; o CPF é armazenado com 11 dígitos. Os demais dados são opcionais. `GET /api/patients?search=...` pesquisa nome ou CPF e mantém o retorno em formato de lista. Criação, edição e exclusão geram um registro de auditoria com usuário, ação e identificador do paciente, sem armazenar o conteúdo do cadastro no registro. Alterações inválidas retornam 422. A edição aceita campos parciais; não há exclusão pela interface.

O endereço mantém o campo `address` existente e acrescenta `postal_code` (8 dígitos, com ou sem hífen), `address_number` e `address_complement`, todos opcionais. O convênio armazena o nome em `health_insurance` e, quando selecionado da lista, o número de registro em `health_insurance_ans_id` (6 dígitos); registros antigos sem número permanecem disponíveis. O catálogo é um retrato das operadoras ativas publicado pela ANS em 09/12/2026, em `frontend/src/data/operadoras-ans.json`. Ele inclui operadoras e administradoras e não indica quais convênios são aceitos pela clínica; requer atualização periódica e posterior configuração de credenciamento. Fonte: https://dadosabertos.ans.gov.br/FTP/PDA/operadoras_de_plano_de_saude_ativas/ .

Ao digitar um CEP completo, o navegador consulta o serviço público ViaCEP (`https://viacep.com.br`) e sugere o logradouro, bairro, cidade e estado no campo de endereço; número e complemento permanecem manuais. A consulta envia o CEP ao provedor e exige conexão com a internet. Se não houver resposta ou o CEP não for encontrado, o endereço pode ser informado manualmente. Para verificar o tratamento das respostas, execute `node --test src/services/cep.test.js` em `frontend`.

O sistema está em desenvolvimento e ainda precisa de controles adicionais de segurança e privacidade antes de receber dados reais. Os testes locais podem ser executados em `backend` com `php artisan test`.

## Agenda de consultas

`GET /api/appointments?date=AAAA-MM-DD` lista consultas do dia. Administradores e recepção consultam todas; médicos consultam somente as suas; financeiro não tem acesso. `GET /api/appointment-doctors` fornece os médicos ativos à administração e recepção. `POST /api/appointments` e `PUT /api/appointments/{id}` são restritos à administração e recepção e recebem `patient_id`, `doctor_id`, `starts_at` e `ends_at` no formato `AAAA-MM-DDTHH:mm`, além de `status` (`scheduled`, `confirmed`, `arrived`, `completed`, `cancelled`). Os horários representam o horário de Brasília (`America/Sao_Paulo`), armazenado como data e hora local sem offset: 09:00 informado é exibido como 09:00, independentemente do fuso do dispositivo. Integrações futuras devem interpretar esses valores nesse fuso, e não como UTC. Cancelamento preserva o histórico; consultas canceladas não ocupam horário. Horários ativos sobrepostos do mesmo médico são rejeitados com 422. A criação e edição são registradas em auditoria. Pacientes vinculados a consultas não podem ser excluídos.

Esta primeira agenda não configura horários de trabalho, notificações, recorrência, fuso por unidade ou prontuário. Teste apenas com dados fictícios até que os demais controles de segurança sejam implementados.

### Check-in

Administração e recepção podem usar `POST /api/appointments/{id}/check-in` para registrar a chegada de um paciente cuja consulta começa no dia atual de Brasília. Consultas agendadas ou confirmadas passam a `arrived`; uma repetição em consulta já marcada como chegada retorna o estado atual sem criar outro registro de auditoria. Consultas canceladas, concluídas ou de outros dias retornam 409. A operação altera apenas o status, registra a ação `checked_in` e preserva os demais dados da consulta. A tela pode ser atualizada manualmente; ela não é uma fila de chamada automática.

### Atendimento médico inicial

O médico responsável pela consulta tem acesso a `GET /api/appointments/{id}/clinical-notes` para ler as anotações daquele atendimento, `POST` na mesma rota para acrescentar uma evolução e `POST /api/appointments/{id}/complete` para concluí-lo. Os demais perfis e outros médicos recebem 403. Cada evolução tem autor e data, é cifrada no banco com a chave Laravel e não pode ser editada ou apagada pela aplicação. A consulta precisa estar com chegada registrada ou concluída para adicionar uma evolução; após a conclusão é possível acrescentar uma complementação. A conclusão exige chegada registrada e ao menos uma evolução. Uma consulta com anotações não pode ser transferida para outro médico ou paciente nem remarcada; sua situação não pode voltar a agendada, confirmada ou cancelada. Uma conclusão não pode ser revertida pela edição administrativa. Leituras, inclusões e conclusão são auditadas sem registrar o conteúdo clínico na auditoria. Preserve com segurança a `APP_KEY`: sua perda impede a leitura dos textos cifrados.

Esta é uma base de desenvolvimento, não um prontuário completo ou pronto para uso clínico. Use somente dados fictícios até implementar e validar os controles de segurança, privacidade, retenção, recuperação e requisitos aplicáveis com profissionais responsáveis.

## Assistentes por setor

Cada perfil tem um assistente de perguntas e respostas, escolhido no servidor conforme o perfil autenticado. Ele não consulta dados da clínica nem executa ações. A conversa fica somente na memória da página até ela ser fechada ou recarregada; até 12 mensagens anteriores são enviadas junto com cada pergunta para manter o contexto. `POST /api/assistant/messages` requer autenticação e recebe `message` e `history` (lista opcional de pares `role` e `content`, apenas papéis `user` e `assistant`); responde com `reply` ou erro genérico. Há limite de 10 solicitações por minuto por usuário.

Para ativar, configure `OPENAI_API_KEY` e, opcionalmente, `OPENAI_MODEL` no `.env` do backend. Reinicie o servidor Laravel e limpe a configuração em cache, se houver. O projeto utiliza a API Responses da OpenAI e `store: false`; as solicitações podem gerar custos. As mensagens enviadas saem do sistema para o provedor, que ainda pode manter registros para monitoramento conforme suas políticas. Não envie informações pessoais, de pacientes ou outros dados sensíveis; esta versão não foi aprovada para dados reais de saúde. A chave nunca deve ser adicionada ao frontend ou ao Git. Confira https://developers.openai.com/api/docs/guides/your-data e https://openai.com/api/pricing/ antes do uso.

No assistente, o botão de ditado usa reconhecimento de voz do navegador em português. O usuário precisa permitir o microfone e revisar o texto antes de enviar. O suporte varia por navegador e o áudio pode ser enviado a um serviço externo do próprio navegador; não dite dados sensíveis. A leitura de respostas usa a voz disponível no dispositivo/navegador e pode ser acionada manualmente ou ligada automaticamente enquanto a página estiver aberta.
