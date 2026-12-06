/**
 * Route every way an Inertia request can fail to the same handler. `onError`
 * only covers validation errors, and gets them: throttle (429), an expired
 * party (403), CSRF (419) or a missing record (404) answer with a non-Inertia
 * response, and a dropped connection never answers at all. Returning false
 * keeps Inertia from opening its raw error dialog over the page.
 */
export function onAnyFailure(handle: (errors?: Record<string, string>) => void) {
    return {
        onError: (errors: Record<string, string>) => handle(errors),
        onHttpException: () => {
            handle();
            return false;
        },
        onNetworkError: () => {
            handle();
            return false;
        },
    };
}
