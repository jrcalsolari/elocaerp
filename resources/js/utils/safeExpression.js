/**
 * Avaliador de fórmulas aritméticas seguras (sem eval/new Function) para os simuladores do copiloto.
 * Mesma gramática de app/Support/Expressions/SafeExpression.php — paridade coberta por
 * tests/fixtures/safe-expression/cases.json (rodado nos dois lados).
 */

const MAX_LENGTH = 500;

const FUNCTIONS = { min: [1, 8], max: [1, 8], abs: [1, 1], round: [1, 2], pow: [2, 2], if: [3, 3] };

export class SafeExpressionError extends Error {}

function tokenize(source) {
    const tokens = [];
    let index = 0;

    while (index < source.length) {
        const rest = source.slice(index);
        const char = source[index];

        if (/\s/.test(char)) {
            index += 1;
            continue;
        }

        let match = rest.match(/^\d+(?:\.\d+)?/);

        if (match) {
            tokens.push({ type: 'number', value: match[0] });
            index += match[0].length;
            continue;
        }

        match = rest.match(/^[a-z_][a-z0-9_]*/);

        if (match) {
            tokens.push({ type: 'identifier', value: match[0] });
            index += match[0].length;
            continue;
        }

        match = rest.match(/^(>=|<=|==|!=|[+\-*/(),<>])/);

        if (match) {
            tokens.push({ type: 'operator', value: match[0] });
            index += match[0].length;
            continue;
        }

        throw new SafeExpressionError(`Caractere não permitido: ${char}`);
    }

    return tokens;
}

export function parseExpression(source) {
    if (typeof source !== 'string' || source.length > MAX_LENGTH) {
        throw new SafeExpressionError('Fórmula inválida.');
    }

    const tokens = tokenize(source);
    let position = 0;

    const peek = (operators) => {
        const token = tokens[position];

        return token !== undefined && token.type === 'operator' && operators.includes(token.value);
    };

    const consume = (operator) => {
        if (peek([operator])) {
            position += 1;

            return true;
        }

        return false;
    };

    const expect = (operator) => {
        if (!consume(operator)) {
            throw new SafeExpressionError(`Esperado "${operator}".`);
        }
    };

    let parseComparison;

    const parsePrimary = () => {
        const token = tokens[position];

        if (token === undefined) {
            throw new SafeExpressionError('Fórmula incompleta.');
        }

        position += 1;

        if (token.type === 'number') {
            return { type: 'number', value: Number(token.value) };
        }

        if (token.type === 'identifier') {
            if (peek(['('])) {
                if (!Object.prototype.hasOwnProperty.call(FUNCTIONS, token.value)) {
                    throw new SafeExpressionError(`Função não permitida: ${token.value}`);
                }

                expect('(');
                const args = [];

                if (!peek([')'])) {
                    do {
                        args.push(parseComparison());
                    } while (consume(','));
                }

                expect(')');
                const [min, max] = FUNCTIONS[token.value];

                if (args.length < min || args.length > max) {
                    throw new SafeExpressionError(`Quantidade de argumentos inválida em ${token.value}.`);
                }

                return { type: 'call', name: token.value, args };
            }

            return { type: 'variable', name: token.value };
        }

        if (token.value === '(') {
            const node = parseComparison();
            expect(')');

            return node;
        }

        throw new SafeExpressionError(`Símbolo inesperado: ${token.value}`);
    };

    const parseUnary = () => {
        if (peek(['-', '+'])) {
            const operator = tokens[position].value;
            position += 1;
            const operand = parseUnary();

            return operator === '-' ? { type: 'negate', operand } : operand;
        }

        return parsePrimary();
    };

    const parseMultiplicative = () => {
        let node = parseUnary();

        while (peek(['*', '/'])) {
            const operator = tokens[position].value;
            position += 1;
            node = { type: 'binary', operator, left: node, right: parseUnary() };
        }

        return node;
    };

    const parseAdditive = () => {
        let node = parseMultiplicative();

        while (peek(['+', '-'])) {
            const operator = tokens[position].value;
            position += 1;
            node = { type: 'binary', operator, left: node, right: parseMultiplicative() };
        }

        return node;
    };

    parseComparison = () => {
        const left = parseAdditive();

        if (peek(['>', '>=', '<', '<=', '==', '!='])) {
            const operator = tokens[position].value;
            position += 1;

            return { type: 'binary', operator, left, right: parseAdditive() };
        }

        return left;
    };

    const ast = parseComparison();

    if (position < tokens.length) {
        throw new SafeExpressionError(`Símbolo inesperado: ${tokens[position].value}`);
    }

    return ast;
}

/** Arredonda "metade para longe do zero", igual ao round() do PHP. */
function roundHalfAwayFromZero(value, decimals) {
    const factor = 10 ** decimals;
    const scaled = Math.abs(value) * factor;
    const rounded = Math.round(scaled + 1e-9) / factor;

    return value < 0 ? -rounded : rounded;
}

function evaluateNode(node, variables) {
    switch (node.type) {
        case 'number':
            return node.value;
        case 'variable': {
            const value = Object.prototype.hasOwnProperty.call(variables, node.name) ? variables[node.name] : null;
            const numeric = typeof value === 'string' ? Number(value) : value;

            return typeof numeric === 'number' && Number.isFinite(numeric) ? numeric : null;
        }
        case 'negate': {
            const operand = evaluateNode(node.operand, variables);

            return operand === null ? null : -operand;
        }
        case 'binary': {
            const left = evaluateNode(node.left, variables);
            const right = evaluateNode(node.right, variables);

            if (left === null || right === null) {
                return null;
            }

            switch (node.operator) {
                case '+': return left + right;
                case '-': return left - right;
                case '*': return left * right;
                case '/': return right === 0 ? null : left / right;
                case '>': return left > right ? 1 : 0;
                case '>=': return left >= right ? 1 : 0;
                case '<': return left < right ? 1 : 0;
                case '<=': return left <= right ? 1 : 0;
                case '==': return Math.abs(left - right) < 1e-9 ? 1 : 0;
                case '!=': return Math.abs(left - right) >= 1e-9 ? 1 : 0;
                default: return null;
            }
        }
        case 'call': {
            if (node.name === 'if') {
                const condition = evaluateNode(node.args[0], variables);

                if (condition === null) {
                    return null;
                }

                return evaluateNode(node.args[condition !== 0 ? 1 : 2], variables);
            }

            const values = node.args.map((arg) => evaluateNode(arg, variables));

            if (values.some((value) => value === null)) {
                return null;
            }

            switch (node.name) {
                case 'min': return Math.min(...values);
                case 'max': return Math.max(...values);
                case 'abs': return Math.abs(values[0]);
                case 'round': return roundHalfAwayFromZero(values[0], Math.trunc(values[1] ?? 0));
                case 'pow': return Math.abs(values[1]) > 1000 ? null : values[0] ** values[1];
                default: return null;
            }
        }
        default:
            return null;
    }
}

/**
 * Avalia a fórmula; divisão por zero ou valor ausente → null.
 * @param {string|object} expression fórmula ou AST já parseada
 * @param {Record<string, number|null>} variables
 */
export function evaluateExpression(expression, variables = {}) {
    const ast = typeof expression === 'string' ? parseExpression(expression) : expression;
    const result = evaluateNode(ast, variables);

    return result === null || !Number.isFinite(result) ? null : result;
}

/** Avalia sem lançar: fórmula inválida também vira null. */
export function safeEvaluate(expression, variables = {}) {
    try {
        return evaluateExpression(expression, variables);
    } catch {
        return null;
    }
}
