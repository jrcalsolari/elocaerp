const VIDEOS = {
    'partners.clients.index::list': {
        src: '/videos/gestaohub-demo-cadastro-clientes.mp4',
        title: 'Como cadastrar um cliente',
        subtitle: 'Assista ao passo a passo da tela de cadastro',
    },
    'partners.clients.index::create': {
        src: '/videos/gestaohub-demo-cadastro-clientes.mp4',
        title: 'Como cadastrar um cliente',
        subtitle: 'Assista ao passo a passo da tela de cadastro',
    },
    'partners.clients.index::edit': {
        src: '/videos/gestaohub-demo-cadastro-clientes.mp4',
        title: 'Como cadastrar um cliente',
        subtitle: 'Assista ao passo a passo da tela de cadastro',
    },
};

export function resolveVideoForTourKey(key) {
    return VIDEOS[key] ?? null;
}
