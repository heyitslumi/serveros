export function rememberPayload(remember: boolean): { remember?: string } {
    return remember ? { remember: '1' } : {};
}
