export function withRemember(data: Record<string, unknown>, remember: boolean): Record<string, unknown> {
    const rest = { ...data };
    delete rest.remember;

    return remember ? { ...rest, remember: '1' } : rest;
}
