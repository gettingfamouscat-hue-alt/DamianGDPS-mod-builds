#include "../src/Results.hpp"
#include <cassert>
int main() {
    assert(supportsNameSorting(0,true)); // Text search.
    assert(supportsNameSorting(1,true)); // Downloaded / default browser.
    assert(supportsNameSorting(2,true)); // Most Liked / normal search.
    assert(supportsNameSorting(4,true)); // Recent.
    assert(!supportsNameSorting(14,true)); // Player search.
    assert(!supportsNameSorting(0,false)); // List search.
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
    NameResults likes; likes.order=2;
    likes.add(10,-20);likes.add(30,100);likes.add(20,-100);likes.add(40,100);
    assert((likes.ids==std::vector<int>{40,30,10,20}));
    likes.order=3;likes.sort();
    assert((likes.ids==std::vector<int>{20,10,40,30}));
    assert(likes.add(10,-200));assert(likes.ids.front()==10&&likes.ids.size()==4);
    likes.order=1;likes.sort();assert((likes.ids==std::vector<int>{40,30,20,10}));
    NameResults server;server.order=0;server.add(20);server.add(50);server.add(10);
    assert((server.ids==std::vector<int>{20,50,10}));
}
