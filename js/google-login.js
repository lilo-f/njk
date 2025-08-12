// Função de callback chamada pela API do Google após o login
function handleCredentialResponse(response) {
  // `response.credential` é o token JWT (ID Token)
  const id_token = response.credential;

  // URL do seu backend PHP para lidar com o login do Google
  const backendUrl = 'http://localhost/trabalhofinal/finalmente/api/google-auth.php';

  // Envia o ID Token para o backend via POST
  fetch(backendUrl, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
    },
    body: `id_token=${id_token}`
  })
  .then(response => {
    if (!response.ok) {
      throw new Error('Erro na autenticação do servidor');
    }
    return response.json();
  })
  .then(data => {
    if (data.success) {
      console.log('Login com Google bem-sucedido:', data);
      // Salva o estado da sessão localmente, se necessário (por exemplo, no localStorage)
      localStorage.setItem('user', JSON.stringify(data.user));
      // Redireciona o usuário para a página principal
      window.location.href = 'home.html';
    } else {
      console.error('Falha no login com Google:', data.message);
      // Exibe uma mensagem de erro para o usuário
      alert('Falha no login com Google: ' + data.message);
    }
  })
  .catch((error) => {
    console.error('Erro:', error);
    alert('Ocorreu um erro ao tentar fazer login com Google.');
  });
}

// Inicializa e renderiza o botão do Google na página
// Esta função é chamada automaticamente quando o script do Google é carregado
function initializeGoogleLogin() {
    google.accounts.id.initialize({
      // Seu Client ID, retirado do arquivo google-auth.php
      client_id: '970818424404-j46cnm3j91kv14ba5srfdmsjcn0bfir2.apps.googleusercontent.com',
      callback: handleCredentialResponse,
    });
  
    // Renderiza o botão de login do Google dentro do elemento com a classe .google-login
    google.accounts.id.renderButton(
      document.querySelector('.google-login'),
      { type: 'standard', theme: 'outline', size: 'large', text: 'continue_with', shape: 'pill' }
    );
  
    // A chamada para `google.accounts.id.prompt()` foi removida, 
    // pois ela exibe a janela de login automaticamente.
    // O login agora é iniciado apenas com o clique no botão.
  }
  
  // Chama a função de inicialização quando a página é carregada
  window.onload = function() {
    initializeGoogleLogin();
  };