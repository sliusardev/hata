/**
 * The public path of a parent a record form offers, read from the parent select's option (`data-path`), so the
 * address in front of the slug follows the select in the browser without a request. Shared by the entry form
 * (`entryForm`) and a public resource's form (`adminForm`, the Address card). `scope` is the element holding the
 * select's options; undefined when there is no such option (no parent chosen, or one the select does not list).
 */
export function optionPath(scope, id) {
    if (!scope || id === '') {
        return undefined;
    }

    return scope.querySelector(`option[data-path][value="${CSS.escape(id)}"]`)?.dataset.path;
}
