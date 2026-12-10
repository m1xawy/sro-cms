<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\News;
use Illuminate\Http\Request;
use Mews\Purifier\Facades\Purifier;

class NewsController extends Controller
{
    public function index()
    {
        $data = News::latest()->paginate(20);

        return view('admin.news.index', compact('data'));
    }

    public function create()
    {
        return view('admin.news.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|in:news,event,update',
            'image' => 'nullable|string|max:2048',
            'published_at' => 'required|date',
            'content' => 'required|string',
            'active' => 'sometimes|boolean',
        ]);

        $validated['author_id'] = auth()->id();
        $validated['active'] = $request->boolean('active');
        $validated['slug'] = News::uniqueSlug($validated['title']);
        $validated['content'] = Purifier::clean($validated['content'], 'full');

        News::create($validated);

        return redirect()->route('admin.news.index')->with('success', 'News created successfully!');
    }

    public function edit(News $news)
    {
        return view('admin.news.edit', ['data' => $news]);
    }

    public function update(Request $request, News $news)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|in:news,event,update',
            'image' => 'nullable|string|max:2048',
            'published_at' => 'required|date',
            'content' => 'required|string',
            'active' => 'sometimes|boolean',
        ]);

        $validated['active'] = $request->boolean('active');

        if ($validated['title'] !== $news->title) {
            $validated['slug'] = News::uniqueSlug($validated['title'], $news->id);
        }

        $validated['content'] = Purifier::clean($validated['content'], 'full');

        $news->update($validated);

        return redirect()->route('admin.news.index')->with('success', 'News updated successfully.');
    }

    public function confirmDelete(News $news)
    {
        return view('admin.news.delete', ['data' => $news]);
    }

    public function destroy(News $news)
    {
        $news->delete();

        return redirect()->route('admin.news.index')->with('success', 'News deleted successfully.');
    }
}
