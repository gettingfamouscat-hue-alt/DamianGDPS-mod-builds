#include "../src/Results.hpp"
#include <cassert>
int main() {
    NameResults results;
    results.add(100); // A matching level on the first raw Recent page.
    assert(results.needsMore()); // A single match must not stop the search.
    results.add(80); results.add(60); // Matches found on later raw pages.
    assert(results.ids.size() == 3 && results.needsMore());
    results.next(); assert(results.page == 0); // Fill a partial page first.
    for (int id = 59; id >= 53; --id) results.add(id);
    assert(results.ids.size() == 10 && !results.needsMore() && results.canNext());
    results.next(); assert(results.page == 1 && results.needsMore());
    results.add(40); results.add(35); results.more = false;
    assert(!results.needsMore() && !results.canNext());
    assert(results.ids[10] == 40 && results.ids[11] == 35);
    assert(!results.add(80)); // Moving Recent pages cannot duplicate a level.
    results.add(120); assert(results.ids.front() == 120); // Newest first.
    results.previous(); assert(results.page == 0);
    NameResults empty; empty.next(); empty.clamp(); assert(empty.page == 0);
    NameResults full; for (int id = 1; id <= 10; ++id) full.add(id);
    full.next(); full.clamp(); assert(full.page == 0); // Keep existing results when an older batch has no matches.
}
