export function withRelationPayload(data, relationKey) {
    if (!relationKey || data == null || typeof data !== 'object' || data instanceof FormData) {
        if (relationKey && data instanceof FormData && !data.has('_relation_entity')) {
            data.append('_relation_entity', relationKey);
            data.append('_relation_modal', '1');
        }

        return data;
    }

    return {
        ...data,
        _relation_entity: relationKey,
        _relation_modal: true,
    };
}

/**
 * Marca o payload como salvamento de modal de relação.
 * Encadeia com form.transform() posterior: o último callback do formulário
 * não pode apagar _relation_entity, senão o servidor redireciona para a
 * listagem da entidade em vez de voltar para a modal de origem.
 */
export function applyRelationTransform(form, relationKey) {
    if (!relationKey) {
        return;
    }

    if (!form.__relationTransformWrapped) {
        const setTransform = form.transform.bind(form);

        form.transform = (callback) => {
            setTransform((data) => withRelationPayload(
                typeof callback === 'function' ? callback(data) : data,
                form.__relationKey,
            ));
        };

        form.__relationTransformWrapped = true;
    }

    form.__relationKey = relationKey;
    form.transform((data) => data);
}

export function relationOnSuccess(onSuccess) {
    return (page) => {
        const record = page.props.flash?.relation_saved?.record ?? null;
        onSuccess?.(record, page);
    };
}
