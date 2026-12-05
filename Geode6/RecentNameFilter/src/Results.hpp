#pragma once
#include <algorithm>
#include <functional>
#include <vector>

struct NameResults {
    static constexpr int pageSize = 10;
    std::vector<int> ids;
    int page = 0;
    bool more = true;
    bool add(int id) {
        auto at = std::lower_bound(ids.begin(), ids.end(), id, std::greater<int>());
        if (id <= 0 || (at != ids.end() && *at == id)) return false;
        ids.insert(at, id); return true;
    }
    bool needsMore() const { return more && static_cast<int>(ids.size()) < (page + 1) * pageSize; }
    bool canNext() const { return more || static_cast<int>(ids.size()) > (page + 1) * pageSize; }
    void next() { if (static_cast<int>(ids.size()) >= (page + 1) * pageSize) ++page; }
    void previous() { page = std::max(0, page - 1); }
    void clamp() { page = std::min(page, ids.empty() ? 0 : static_cast<int>((ids.size() - 1) / pageSize)); }
};
