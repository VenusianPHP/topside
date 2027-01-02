#version 450

/* One quad for each glyph of a run, its corner made from the vertex's index, and its place in units kept. */

layout(std140, set = 0, binding = 0) uniform Glyphs {
    vec4 viewport;
    vec4 linear;
    vec4 origin;
    vec4 color;
} glyphs;

layout(location = 0) in vec2 place;
layout(location = 1) in vec4 box;
layout(location = 2) in uint start;
layout(location = 3) in uint spare;

layout(location = 0) out vec2 at;
layout(location = 1) flat out uvec2 shape;

void main() {
    vec2 corner = vec2(float(gl_VertexIndex & 1), float(gl_VertexIndex >> 1));
    vec2 pixels = mat2(glyphs.linear.xy, glyphs.linear.zw) * (place + mix(box.xy, box.zw, corner)) + glyphs.origin.xy;

    at = mix(box.xy, box.zw, corner);
    shape = uvec2(start, spare);
    gl_Position = vec4(pixels * glyphs.viewport.xy + glyphs.viewport.zw, 0.0, 1.0);
}
